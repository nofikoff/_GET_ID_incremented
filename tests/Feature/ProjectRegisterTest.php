<?php

use App\Http\Middleware\LogApiRequest;
use App\Models\ApiLog;
use App\Models\KeyType;
use App\Models\Project;
use App\Models\ProjectKeyType;
use App\Models\User;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;

// Spec 005: any token registers the project of its origin and enables types in it with the last numbers taken.

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->withToken($this->user->createToken('laptop')->plainTextToken);
    KeyType::factory()->create(['code' => 'ADR', 'name' => 'Architecture Decision Record']);
    KeyType::factory()->create(['code' => 'spec', 'name' => 'Specification']);

    $this->register = fn (array $body = []) => $this->postJson('api/v1/projects/register', [
        'origin' => 'git@gitlab.cas.ai:team/sandbox.git',
        'types' => [['code' => 'ADR', 'seed_sequence' => 0], ['code' => 'spec', 'seed_sequence' => 0]],
        ...$body,
    ]);
    $this->issue = fn (string $type) => $this->postJson('api/v1/sequence/next', ['project_key' => 'gitlab.cas.ai/team/sandbox', 'type' => $type, 'name' => 'first-decision']);
    $this->state = fn (): array => [
        Project::query()->get()->map->only(['key', 'name', 'description', 'repo_url', 'is_active', 'created_by'])->all(),
        ProjectKeyType::query()->orderBy('id')->get()->map->only(['key_type_id', 'seed_sequence', 'last_sequence', 'is_enabled'])->all(),
    ];
});

// US1 (FR-001, FR-002, FR-006, FR-007)

test('a user without the administrator role registers a new repository and gets its first number', function () {
    expect($this->user->isAdmin())->toBeFalse();

    ($this->register)()
        ->assertCreated()
        ->assertExactJson([
            'project_key' => 'gitlab.cas.ai/team/sandbox',
            'registered' => true,
            'active' => true,
            'name' => 'sandbox',
            'types' => [
                ['code' => 'ADR', 'name' => 'Architecture Decision Record', 'next_number' => 1],
                ['code' => 'spec', 'name' => 'Specification', 'next_number' => 1],
            ],
            'hint' => null,
            'is_new' => true,
        ]);

    expect(Project::query()->sole())
        ->repo_url->toBe('git@gitlab.cas.ai:team/sandbox.git')
        ->description->toBeNull()
        ->created_by->toBe($this->user->id);
    ($this->issue)('ADR')->assertOk()->assertJsonPath('sequence_number', 1);
});

test('a name and a description given are kept', function () {
    ($this->register)(['name' => 'Sandbox', 'description' => 'Playground'])->assertCreated()->assertJsonPath('name', 'Sandbox');

    expect(Project::query()->sole()->description)->toBe('Playground');
});

test('a refused registration creates neither the project nor any pair', function (Closure $arrange, array $body, string $field) {
    $arrange();

    ($this->register)($body)->assertStatus(422)->assertJsonValidationErrors([$field]);

    expect(Project::query()->count())->toBe(0)->and(ProjectKeyType::query()->count())->toBe(0);
})->with([
    'an undeclared field' => [fn () => null, ['key' => 'gitlab.cas.ai/team/other'], 'key'],
    'no types' => [fn () => null, ['types' => []], 'types'],
    'a type given twice' => [fn () => null, ['types' => [['code' => 'ADR', 'seed_sequence' => 0], ['code' => 'adr', 'seed_sequence' => 3]]], 'types.1.code'],
    'an unknown type' => [fn () => null, ['types' => [['code' => 'RFC', 'seed_sequence' => 0]]], 'types.0.code'],
    'a retired type' => [fn () => KeyType::query()->where('code', 'spec')->update(['is_active' => false]), [], 'types.1.code'],
    'no origin' => [fn () => null, ['origin' => ''], 'origin'],
    'a description longer than the column holds' => [fn () => null, ['description' => str_repeat('d', 16001)], 'description'],
]);

// Found by review: a key the projects.key column cannot hold reached the INSERT and answered 500.
test('an origin whose key is longer than 255 characters is refused, not failed', function () {
    ($this->register)(['origin' => 'https://gitlab.cas.ai/team/'.str_repeat('a', 240)])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'origin_unparsable');

    expect(Project::query()->count())->toBe(0);
});

test('an origin that is not a repository address is refused as resolution refuses it', function () {
    ($this->register)(['origin' => 'not a repository'])->assertStatus(422)->assertJsonPath('error.code', 'origin_unparsable');

    expect(Project::query()->count())->toBe(0);
});

test('without a token the request is refused before anything is registered', function () {
    $this->app['auth']->forgetGuards();

    $this->withoutToken()->postJson('api/v1/projects/register', ['origin' => 'git@gitlab.cas.ai:team/sandbox.git'])
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'unauthenticated');

    expect(Project::query()->count())->toBe(0);
});

// FR-013: the route sits in the api group, so it spends the token's getid budget and reaches the journal.
test('a registration spends the token budget and is journaled like any other call', function () {
    $route = app('router')->getRoutes()->match(Request::create('api/v1/projects/register', 'POST'));
    $middleware = app('router')->gatherRouteMiddleware($route);

    ($this->register)()->assertCreated();

    expect($middleware)->toContain(Authenticate::class.':sanctum', ThrottleRequests::class.':getid', LogApiRequest::class)
        ->and(ApiLog::query()->sole())
        ->user_id->toBe($this->user->id)
        ->endpoint->toBe('/api/v1/projects/register')
        ->status_code->toBe(201);
});

// US2 (FR-003, FR-005)

test('the numbering continues after the last numbers the repository has taken', function () {
    ($this->register)(['types' => [['code' => 'ADR', 'seed_sequence' => 12], ['code' => 'spec', 'seed_sequence' => 4]]])
        ->assertCreated()
        ->assertJsonPath('types.0.next_number', 13)
        ->assertJsonPath('types.1.next_number', 5);

    ($this->issue)('ADR')->assertOk()->assertJsonPath('sequence_number', 13);
    ($this->issue)('spec')->assertOk()->assertJsonPath('sequence_number', 5);
});

test('a type without a valid last taken number is refused', function (array $type) {
    ($this->register)(['types' => [$type]])->assertStatus(422)->assertJsonValidationErrors(['types.0.seed_sequence']);

    expect(Project::query()->count())->toBe(0);
})->with([
    'missing' => [['code' => 'ADR']],
    'negative' => [['code' => 'ADR', 'seed_sequence' => -1]],
    'not a number' => [['code' => 'ADR', 'seed_sequence' => 'twelve']],
]);

// US3 (FR-008)

test('a repeat in the other address form returns the project as it is and changes nothing', function () {
    ($this->register)(['name' => 'Sandbox', 'types' => [['code' => 'ADR', 'seed_sequence' => 12], ['code' => 'spec', 'seed_sequence' => 4]]])->assertCreated();
    $before = ($this->state)();

    ($this->register)([
        'origin' => 'https://gitlab.cas.ai/team/sandbox',
        'name' => 'Other',
        'description' => 'Other',
        'types' => [['code' => 'ADR', 'seed_sequence' => 0]],
    ])
        ->assertOk()
        ->assertJsonPath('is_new', false)
        ->assertJsonPath('name', 'Sandbox')
        ->assertJsonPath('types.0.next_number', 13)
        ->assertJsonPath('types.1.next_number', 5);

    expect(($this->state)())->toBe($before);
});

test('a repeat leaves a retired project retired and a disabled pair disabled', function () {
    ($this->register)()->assertCreated();
    Project::query()->update(['is_active' => false]);
    ProjectKeyType::query()->whereRelation('keyType', 'code', 'spec')->update(['is_enabled' => false]);
    $before = ($this->state)();

    ($this->register)()
        ->assertOk()
        ->assertJsonPath('is_new', false)
        ->assertJsonPath('active', false)
        ->assertJsonPath('hint', fn (?string $hint) => $hint !== null);

    expect(($this->state)())->toBe($before);
});
