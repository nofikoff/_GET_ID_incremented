<?php

use App\Actions\Registry\CreateProject;
use App\Actions\Registry\RegisterProject;
use App\Actions\Registry\WithdrawIdentifier;
use App\Domain\Sequence\SequenceIssuer;
use App\Models\Identifier;
use App\Models\KeyType;
use App\Models\Project;
use App\Models\ProjectKeyType;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;

// FR-019: every registry change leaves a trace in the application log — who, what and "before → after".

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    Sanctum::actingAs($this->admin);
    Log::spy();

    $this->trace = fn (string $operation, string $entity, int $entityId, array $changes): array => [
        'admin_id' => $this->admin->id,
        'admin_email' => $this->admin->email,
        'operation' => $operation,
        'entity' => $entity,
        'entity_id' => $entityId,
        'changes' => $changes,
    ];
});

/**
 * @return ArrayObject<int, array<string, mixed>> filled with the context of each registry change as it is traced
 */
function registryTraces(): ArrayObject
{
    $traces = new ArrayObject;
    Log::shouldReceive('info')
        ->with('registry change', Mockery::type('array'))
        ->andReturnUsing(fn (string $message, array $context) => $traces->append($context));

    return $traces;
}

test('a project registered over REST is traced with the fields it was created with', function () {
    $traces = registryTraces();

    $this->postJson('api/v1/admin/projects', ['repo_url' => 'git@gitlab.cas.ai:team/backend.git', 'name' => 'Backend'])->assertCreated();

    expect($traces->getArrayCopy())->toBe([($this->trace)('create', 'project', Project::query()->sole()->id, [
        'key' => [null, 'gitlab.cas.ai/team/backend'],
        'name' => [null, 'Backend'],
        'repo_url' => [null, 'git@gitlab.cas.ai:team/backend.git'],
        'is_active' => [null, true],
        'is_private' => [null, false],
    ])]);
});

// Spec 006, FR-017: privacy is switched in the console, and each switch is traced like any other field.
test('switching privacy in the console is traced before and after', function () {
    $project = Project::factory()->for($this->admin, 'creator')->create();
    $traces = registryTraces();

    $this->actingAs($this->admin, 'web');
    $this->patch(route('admin.projects.update', $project), ['is_private' => '1'])->assertSessionHasNoErrors();
    $this->patch(route('admin.projects.update', $project), ['is_private' => '0'])->assertSessionHasNoErrors();

    expect($traces->getArrayCopy())->toBe([
        ($this->trace)('update', 'project', $project->id, ['is_private' => [false, true]]),
        ($this->trace)('update', 'project', $project->id, ['is_private' => [true, false]]),
    ]);
});

test('a project update is traced with the changed fields only, before and after', function () {
    $project = Project::factory()->create(['name' => 'Backend', 'description' => 'Main API']);
    $traces = registryTraces();

    $this->patchJson("api/v1/admin/projects/{$project->id}", ['name' => 'Backend API', 'description' => 'Main API'])->assertOk();
    $this->patchJson("api/v1/admin/projects/{$project->id}", ['is_active' => false])->assertOk();

    expect($traces->getArrayCopy())->toBe([
        ($this->trace)('update', 'project', $project->id, ['name' => ['Backend', 'Backend API']]),
        ($this->trace)('update', 'project', $project->id, ['is_active' => [true, false]]),
    ]);
});

test('a key type registered and changed over REST is traced', function () {
    $traces = registryTraces();

    $this->postJson('api/v1/admin/key-types', ['code' => 'RFC', 'name' => 'RFC'])->assertCreated();
    $keyType = KeyType::query()->sole();
    $this->patchJson("api/v1/admin/key-types/{$keyType->id}", ['name' => 'Request for Comments'])->assertOk();

    expect($traces->getArrayCopy())->toBe([
        ($this->trace)('create', 'key_type', $keyType->id, [
            'code' => [null, 'RFC'],
            'name' => [null, 'RFC'],
            'is_active' => [null, true],
        ]),
        ($this->trace)('update', 'key_type', $keyType->id, ['name' => ['RFC', 'Request for Comments']]),
    ]);
});

test('a set of key types is traced by the types it changed', function () {
    $pair = enabledPair(counter: ['seed_sequence' => 7]);
    KeyType::factory()->create(['code' => 'spec']);
    $traces = registryTraces();
    $setTypes = fn (array $types) => $this->putJson("api/v1/admin/projects/{$pair->project_id}/key-types", ['types' => $types])->assertOk();

    $setTypes([['code' => 'ADR'], ['code' => 'spec', 'seed_sequence' => 12]]);
    $setTypes([['code' => 'spec']]);

    expect($traces->getArrayCopy())->toBe([
        ($this->trace)('set_key_types', 'project', $pair->project_id, [
            'spec' => ['enabled' => [null, true], 'seed_sequence' => [null, 12]],
        ]),
        ($this->trace)('set_key_types', 'project', $pair->project_id, [
            'ADR' => ['enabled' => [true, false]],
        ]),
    ]);
});

test('a request that changes nothing leaves no trace', function () {
    $pair = enabledPair(project: ['name' => 'Backend'], keyType: ['name' => 'Decision'], counter: ['seed_sequence' => 7]);

    $this->patchJson("api/v1/admin/projects/{$pair->project_id}", ['name' => 'Backend'])->assertOk();
    $this->patchJson("api/v1/admin/key-types/{$pair->key_type_id}", ['name' => 'Decision'])->assertOk();
    $this->putJson("api/v1/admin/projects/{$pair->project_id}/key-types", ['types' => [['code' => 'ADR', 'seed_sequence' => 7]]])->assertOk();

    Log::shouldNotHaveReceived('info');
});

test('a refused request leaves no trace', function () {
    $pair = enabledPair(counter: ['last_sequence' => 5]);

    $this->putJson("api/v1/admin/projects/{$pair->project_id}/key-types", ['types' => [['code' => 'ADR', 'seed_sequence' => 2]]])
        ->assertStatus(422);

    Log::shouldNotHaveReceived('info');
});

test('a change whose transaction rolls back leaves no trace', function () {
    $traces = registryTraces();

    expect(fn () => DB::transaction(function () {
        app(CreateProject::class)($this->admin, ['repo_url' => 'git@gitlab.cas.ai:team/backend.git', 'name' => 'Backend']);

        throw new RuntimeException('a later step of the same change failed');
    }))->toThrow(RuntimeException::class);

    expect($traces->getArrayCopy())->toBe([])
        ->and(Project::query()->count())->toBe(0);
});

// Spec 005, FR-012: a self-registration is traced under the user who made it, in the same fields as an administrator's.
test('a self-registration is traced as a project creation and a set of key types, under the registering user', function () {
    $user = User::factory()->create();
    KeyType::factory()->create(['code' => 'ADR']);
    $traces = registryTraces();

    app(RegisterProject::class)($user, 'git@gitlab.cas.ai:team/sandbox.git', null, null, [['code' => 'ADR', 'seed_sequence' => 12]]);

    $project = Project::query()->sole();
    expect($traces->getArrayCopy())->toBe([
        [...($this->trace)('create', 'project', $project->id, [
            'key' => [null, 'gitlab.cas.ai/team/sandbox'],
            'name' => [null, 'sandbox'],
            'repo_url' => [null, 'git@gitlab.cas.ai:team/sandbox.git'],
            'is_active' => [null, true],
            'is_private' => [null, false],
        ]), 'admin_id' => $user->id, 'admin_email' => $user->email],
        [...($this->trace)('set_key_types', 'project', $project->id, [
            'ADR' => ['enabled' => [null, true], 'seed_sequence' => [null, 12]],
        ]), 'admin_id' => $user->id, 'admin_email' => $user->email],
    ]);
});

test('a repeated self-registration leaves no trace', function () {
    KeyType::factory()->create(['code' => 'ADR']);
    $register = fn () => app(RegisterProject::class)($this->admin, 'git@gitlab.cas.ai:team/sandbox.git', null, null, [['code' => 'ADR', 'seed_sequence' => 0]]);
    $register();
    $traces = registryTraces();

    expect($register()->isNew)->toBeFalse()
        ->and($traces->getArrayCopy())->toBe([]);
});

// Research R6: validation has passed by then, so the refusal arrives from replace() and must undo the project too.
test('a self-registration refused by a type retired after validation leaves neither the project nor a trace', function () {
    KeyType::factory()->create(['code' => 'ADR', 'is_active' => false]);
    $traces = registryTraces();

    expect(fn () => app(RegisterProject::class)($this->admin, 'git@gitlab.cas.ai:team/sandbox.git', null, null, [['code' => 'ADR', 'seed_sequence' => 0]]))
        ->toThrow(fn (ValidationException $refused) => expect($refused->errors())->toHaveKey('types.0.code'));

    expect(Project::query()->count())->toBe(0)
        ->and(ProjectKeyType::query()->count())->toBe(0)
        ->and($traces->getArrayCopy())->toBe([]);
});

test('a trace that cannot be written is reported, and the change stands', function () {
    $failure = new RuntimeException('log channel is unavailable');
    Log::shouldReceive('info')->with('registry change', Mockery::type('array'))->andThrow($failure);

    $this->postJson('api/v1/admin/projects', ['repo_url' => 'git@gitlab.cas.ai:team/backend.git', 'name' => 'Backend'])
        ->assertCreated()
        ->assertJsonPath('key', 'gitlab.cas.ai/team/backend');

    expect(Project::query()->sole()->name)->toBe('Backend')
        ->and(ProjectKeyType::query()->count())->toBe(0);
    Log::shouldHaveReceived('error')->once()->withArgs(
        fn (string $message, array $context = []): bool => ($context['exception'] ?? null) === $failure,
    );
});

test('a withdrawn number is traced with its theme and the counter it rolled back', function () {
    $pair = enabledPair(counter: ['seed_sequence' => 31]);
    $issuer = app(SequenceIssuer::class);
    $issuer->issue('gitlab.cas.ai/team/backend', 'ADR', 'test-spec');
    $tail = Identifier::query()->where('sequence_number', $issuer->issue('gitlab.cas.ai/team/backend', 'ADR', 'test2')->sequenceNumber)->sole();
    $traces = registryTraces();

    app(WithdrawIdentifier::class)($this->admin, $tail);

    expect($traces->getArrayCopy())->toBe([($this->trace)('withdraw_identifier', 'project', $pair->project_id, [
        'ADR' => [
            'sequence_number' => [33, null],
            'name' => ['test2', null],
            'last_sequence' => [33, 32],
        ],
    ])]);
});

test('a withdrawal whose trace cannot be written still stands', function () {
    enabledPair();
    $issued = app(SequenceIssuer::class)->issue('gitlab.cas.ai/team/backend', 'ADR', 'test');
    Log::shouldReceive('info')->with('registry change', Mockery::type('array'))->andThrow(new RuntimeException('log channel is unavailable'));

    app(WithdrawIdentifier::class)($this->admin, Identifier::query()->where('sequence_number', $issued->sequenceNumber)->sole());

    expect(Identifier::query()->count())->toBe(0);
    Log::shouldHaveReceived('error')->once();
});
