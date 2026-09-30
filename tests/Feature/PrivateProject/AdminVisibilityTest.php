<?php

use App\Models\Identifier;
use App\Models\KeyType;
use App\Models\Project;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

// Spec 006, US2: to an administrator who did not create it, a private project does not exist.

beforeEach(function () {
    $this->creator = User::factory()->admin()->create();
    $this->other = User::factory()->admin()->create();
    $this->pair = enabledPair(
        Project::factory()->for($this->creator, 'creator')->private()->create(['repo_url' => 'git@gitlab.cas.ai:team/secret.git', 'name' => 'Secret']),
        counter: ['last_sequence' => 1],
    );
    $this->project = $this->pair->project;
    $this->identifier = Identifier::factory()->for($this->project)->for($this->pair->keyType)->create(['sequence_number' => 1]);
    Project::factory()->create(['repo_url' => 'git@gitlab.cas.ai:team/open.git', 'name' => 'Open']);
});

test('the console list holds the private project for its creator only', function () {
    $this->actingAs($this->other)->get(route('admin.projects.index'))
        ->assertOk()
        ->assertSee('gitlab.cas.ai/team/open')
        ->assertDontSee('gitlab.cas.ai/team/secret')
        ->assertDontSee('Secret');

    $this->actingAs($this->creator)->get(route('admin.projects.index'))->assertOk()->assertSee('gitlab.cas.ai/team/secret');
});

test('the REST list holds the private project for its creator only', function () {
    Sanctum::actingAs($this->other);
    expect($this->getJson('api/v1/admin/projects')->assertOk()->json('data.*.key'))->toBe(['gitlab.cas.ai/team/open']);

    Sanctum::actingAs($this->creator);
    expect($this->getJson('api/v1/admin/projects')->assertOk()->json('data.*.key'))
        ->toBe(['gitlab.cas.ai/team/open', 'gitlab.cas.ai/team/secret']);
});

test('every console route of the project is not found for another administrator, and nothing changes', function (string $method, Closure $url, array $input) {
    $this->actingAs($this->other)->call($method, $url($this), $input)->assertNotFound();

    expect($this->project->refresh())->name->toBe('Secret')->is_active->toBeTrue()->is_private->toBeTrue()
        ->and($this->pair->refresh())->is_enabled->toBeTrue()->last_sequence->toBe(1)
        ->and(Identifier::query()->count())->toBe(1);
})->with([
    'page' => ['GET', fn ($test) => route('admin.projects.show', $test->project), []],
    'update' => ['PATCH', fn ($test) => route('admin.projects.update', $test->project), ['name' => 'Taken', 'is_active' => '0']],
    'privacy' => ['PATCH', fn ($test) => route('admin.projects.update', $test->project), ['is_private' => '0']],
    'key types' => ['PUT', fn ($test) => route('admin.projects.key-types.update', $test->project), ['types' => []]],
    'withdraw' => ['DELETE', fn ($test) => route('admin.projects.identifiers.destroy', [$test->project, $test->identifier]), []],
]);

test('the REST routes of the project answer another administrator exactly as an id that does not exist', function (string $method, string $suffix, array $body) {
    Sanctum::actingAs($this->other);

    $missing = $this->json($method, "api/v1/admin/projects/999999{$suffix}", $body)->assertNotFound();
    $this->json($method, "api/v1/admin/projects/{$this->project->id}{$suffix}", $body)
        ->assertNotFound()
        ->assertExactJson($missing->json());

    expect($this->project->refresh())->name->toBe('Secret')->is_active->toBeTrue()
        ->and($this->pair->refresh()->is_enabled)->toBeTrue();
})->with([
    'update' => ['PATCH', '', ['name' => 'Taken']],
    'key types' => ['PUT', '/key-types', ['types' => []]],
]);

test('the creator reaches every route of the private project', function () {
    $this->actingAs($this->creator);

    $this->get(route('admin.projects.show', $this->project))->assertOk()->assertSee('Secret');
    $this->patch(route('admin.projects.update', $this->project), ['name' => 'Renamed'])->assertSessionHasNoErrors();
    $this->delete(route('admin.projects.identifiers.destroy', [$this->project, $this->identifier]))->assertSessionHasNoErrors();

    expect($this->project->refresh()->name)->toBe('Renamed')
        ->and(Identifier::query()->count())->toBe(0);

    Sanctum::actingAs($this->creator);
    $this->patchJson("api/v1/admin/projects/{$this->project->id}", ['is_active' => false])->assertOk();
    expect($this->project->refresh()->is_active)->toBeFalse();
});

// FR-007: the role check still answers before the project is looked up.
test('a member is refused before the project is looked up, private or missing alike', function () {
    $member = User::factory()->create();

    $this->actingAs($member)->get(route('admin.projects.show', $this->project))->assertForbidden();
    $this->actingAs($member)->get(route('admin.projects.show', 999999))->assertForbidden();

    Sanctum::actingAs($member);
    $this->patchJson("api/v1/admin/projects/{$this->project->id}", ['name' => 'x'])->assertForbidden();
});

test('a project another administrator registers under the same origin is still refused as registered', function () {
    $this->actingAs($this->other)->from(route('admin.projects.create'))
        ->post(route('admin.projects.store'), ['repo_url' => 'https://gitlab.cas.ai/team/secret', 'name' => 'Mine now'])
        ->assertSessionHasErrors('repo_url');

    expect(Project::query()->count())->toBe(2)
        ->and(KeyType::query()->count())->toBe(1);
});
