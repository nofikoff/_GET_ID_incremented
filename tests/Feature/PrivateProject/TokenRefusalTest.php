<?php

use App\Domain\Project\ProjectKey;
use App\Domain\Sequence\Exceptions\PrivateProject;
use App\Domain\Sequence\SequenceIssuer;
use App\Models\Identifier;
use App\Models\Project;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

// Spec 006, US3: another user's token learns nothing about a private project and gets no number from it.

beforeEach(function () {
    $this->creator = User::factory()->create();
    $this->other = User::factory()->admin()->create();
    $this->pair = enabledPair(
        Project::factory()->for($this->creator, 'creator')->private()->create(['repo_url' => 'git@gitlab.cas.ai:team/secret.git', 'name' => 'Secret Name']),
        counter: ['last_sequence' => 7],
    );
    $this->project = $this->pair->project;

    $this->calls = [
        'resolve' => fn () => $this->getJson('api/v1/projects/resolve?origin='.urlencode('git@gitlab.cas.ai:team/secret.git')),
        'next' => fn () => $this->postJson('api/v1/sequence/next', ['project_key' => 'gitlab.cas.ai/team/secret', 'type' => 'ADR', 'name' => 'add-oauth']),
        'list' => fn () => $this->getJson('api/v1/sequence/list?project_key=gitlab.cas.ai/team/secret&type=ADR'),
        'register' => fn () => $this->postJson('api/v1/projects/register', [
            'origin' => 'https://gitlab.cas.ai/team/secret', 'types' => [['code' => 'ADR', 'seed_sequence' => 100]],
        ]),
    ];
});

test('every token operation refuses another user with project_private and gives nothing away', function (string $call) {
    Sanctum::actingAs($this->other);

    $this->calls[$call]()
        ->assertStatus(422)
        ->assertExactJson([
            'message' => PrivateProject::forKey(ProjectKey::fromOrigin('gitlab.cas.ai/team/secret'))->getMessage(),
            'error' => ['code' => 'project_private', 'project_key' => 'gitlab.cas.ai/team/secret'],
        ])
        ->assertDontSee('Secret Name');

    expect($this->pair->refresh())->last_sequence->toBe(7)->seed_sequence->toBe(0)
        ->and(Identifier::query()->count())->toBe(0)
        ->and(Project::query()->count())->toBe(1);
})->with(['resolve', 'next', 'list', 'register']);

test('the refusal tells the assistant to stop and not to register', function () {
    $message = PrivateProject::forKey(ProjectKey::fromOrigin('gitlab.cas.ai/team/secret'))->getMessage();

    expect($message)->toContain('Stop and ask the project owner')->toContain('do not register the project');
});

test('a retired private project is refused the same way as an active one', function (string $call) {
    Sanctum::actingAs($this->other);
    $active = $this->calls[$call]()->json();

    $this->project->update(['is_active' => false]);

    $this->calls[$call]()->assertStatus(422)->assertExactJson($active);
})->with(['resolve', 'next', 'list', 'register']);

test('the creator uses the private project as any other', function () {
    Sanctum::actingAs($this->creator);

    $this->calls['resolve']()->assertOk()->assertJsonPath('registered', true)->assertJsonPath('name', 'Secret Name');
    $this->calls['next']()->assertOk()->assertJsonPath('sequence_number', 8)->assertJsonPath('is_new', true);
    $this->calls['next']()->assertOk()->assertJsonPath('sequence_number', 8)->assertJsonPath('is_new', false);
    $this->calls['list']()->assertOk()->assertJsonPath('items.0.sequence_number', 8);
    $this->calls['register']()->assertOk()->assertJsonPath('is_new', false);

    expect($this->pair->refresh()->seed_sequence)->toBe(0);
});

// FR-013, FR-014: the number stays in the registry; only who may be told about it changes.
test('a number issued to another token before privacy is refused on repeat and returned again once the project is public', function () {
    $this->project->update(['is_private' => false]);
    Sanctum::actingAs($this->other);
    $this->calls['next']()->assertOk()->assertJsonPath('sequence_number', 8);

    $this->project->update(['is_private' => true]);
    $this->calls['next']()->assertStatus(422)->assertJsonPath('error.code', 'project_private');
    expect(Identifier::query()->count())->toBe(1);

    $this->project->update(['is_private' => false]);
    $this->calls['next']()->assertOk()->assertJsonPath('sequence_number', 8)->assertJsonPath('is_new', false);
});

// FR-021: a caller with no user — the getid:issue command — sees public projects only.
test('issuance without a user is refused on a private project', function () {
    expect(fn () => app(SequenceIssuer::class)->issue('gitlab.cas.ai/team/secret', 'ADR', 'x'))->toThrow(PrivateProject::class)
        ->and(fn () => app(SequenceIssuer::class)->list('gitlab.cas.ai/team/secret', 'ADR'))->toThrow(PrivateProject::class);
});

// FR-004: registration has no privacy argument and always yields a public project.
test('a registered project is public, and is_private in the body is refused as unknown', function () {
    Sanctum::actingAs($this->other);

    $this->postJson('api/v1/projects/register', [
        'origin' => 'git@gitlab.cas.ai:team/fresh.git', 'types' => [['code' => 'ADR', 'seed_sequence' => 0]], 'is_private' => true,
    ])->assertStatus(422)->assertJsonValidationErrors('is_private');

    $this->postJson('api/v1/projects/register', [
        'origin' => 'git@gitlab.cas.ai:team/fresh.git', 'types' => [['code' => 'ADR', 'seed_sequence' => 0]],
    ])->assertCreated();

    expect(Project::query()->where('key', 'gitlab.cas.ai/team/fresh')->sole()->is_private)->toBeFalse();
});
