<?php

use App\Models\ApiLog;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Str;

// Spec 006, FR-015: a journal entry about a private project is its creator's alone — including entries written
// while the project was public, before it was registered, and for requests that were refused.

beforeEach(function () {
    $this->creator = User::factory()->admin()->create(['email' => 'creator@cas.ai']);
    $this->other = User::factory()->admin()->create(['email' => 'other@cas.ai']);
    $this->project = enabledPair(
        Project::factory()->for($this->creator, 'creator')->create(['repo_url' => 'git@gitlab.cas.ai:team/secret.git']),
    )->project;

    $this->journal = fn (User $viewer): string => Str::between(
        $this->actingAs($viewer)->get(route('admin.logs.index'))->assertOk()->getContent(),
        '<section id="logs">',
        '</section>',
    );
});

test('an entry records the key of the project its request named', function (Closure $request) {
    $this->withToken($this->creator->createToken('laptop')->plainTextToken);

    $request($this);

    expect(ApiLog::query()->sole()->project_key)->toBe('gitlab.cas.ai/team/secret');
})->with([
    'project_key' => fn ($test) => $test->postJson('api/v1/sequence/next', ['project_key' => 'gitlab.cas.ai/team/secret', 'type' => 'ADR', 'name' => 'x']),
    'origin' => fn ($test) => $test->getJson('api/v1/projects/resolve?origin='.urlencode('https://GitLab.cas.ai/team/secret.git')),
    'admin path' => fn ($test) => $test->patchJson("api/v1/admin/projects/{$test->project->id}", ['name' => 'Renamed']),
    'mcp arguments' => fn ($test) => $test->postJson('mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => [
        'name' => 'list_identifiers', 'arguments' => ['project_key' => 'gitlab.cas.ai/team/secret', 'type' => 'ADR'],
    ]]),
    // The stored payload keeps only the first 4096 bytes; the key is read from the whole input before that.
    'key past the stored head' => fn ($test) => $test->postJson('api/v1/sequence/next', [
        'name' => str_repeat('long theme ', 1000), 'type' => 'ADR', 'project_key' => 'gitlab.cas.ai/team/secret',
    ]),
    'decoy key beside the private one' => fn ($test) => $test->getJson('api/v1/projects/resolve?'.http_build_query([
        'project_key' => 'gitlab.cas.ai/team/unknown', 'origin' => 'git@gitlab.cas.ai:team/secret.git',
    ])),
]);

test('a decoy naming a public project does not make the private project\'s entry public', function () {
    Project::factory()->create(['repo_url' => 'git@gitlab.cas.ai:team/open.git']);
    $this->project->update(['is_private' => true]);
    $this->withToken($this->creator->createToken('laptop')->plainTextToken);

    $this->getJson('api/v1/projects/resolve?'.http_build_query([
        'project_key' => 'gitlab.cas.ai/team/open', 'origin' => 'git@gitlab.cas.ai:team/secret.git',
    ]));

    expect(ApiLog::query()->sole()->project_key)->toBe('gitlab.cas.ai/team/secret')
        ->and(($this->journal)($this->other))->not->toContain('/api/v1/projects/resolve');
});

test('an entry that names no project has no key, and an unregistered project\'s key is kept', function () {
    $this->withToken($this->creator->createToken('laptop')->plainTextToken);

    $this->getJson('api/v1/admin/key-types');
    $this->getJson('api/v1/projects/resolve?origin='.urlencode('git@gitlab.cas.ai:team/unknown.git'));

    expect(ApiLog::query()->orderBy('id')->pluck('project_key')->all())->toBe([null, 'gitlab.cas.ai/team/unknown']);
});

test('the journal hides a private project\'s entries from everyone but its creator', function () {
    ApiLog::factory()->for($this->other)->create(['project_key' => 'gitlab.cas.ai/team/secret', 'endpoint' => '/api/v1/about-secret']);
    ApiLog::factory()->create(['endpoint' => '/api/v1/about-nothing']);

    expect(($this->journal)($this->other))->toContain('/api/v1/about-secret')->toContain('/api/v1/about-nothing');

    $this->project->update(['is_private' => true]);

    expect(($this->journal)($this->other))->not->toContain('/api/v1/about-secret')->toContain('/api/v1/about-nothing')
        ->and(($this->journal)($this->creator))->toContain('/api/v1/about-secret')->toContain('/api/v1/about-nothing');

    $this->project->update(['is_private' => false]);

    expect(($this->journal)($this->other))->toContain('/api/v1/about-secret');
});

test('a refused request of another token is an entry of the project, hidden from its own sender', function () {
    $this->project->update(['is_private' => true]);
    $this->withToken($this->other->createToken('laptop')->plainTextToken);

    $this->postJson('api/v1/sequence/next', ['project_key' => 'gitlab.cas.ai/team/secret', 'type' => 'ADR', 'name' => 'x'])->assertStatus(422);

    expect(ApiLog::query()->sole()->project_key)->toBe('gitlab.cas.ai/team/secret')
        ->and(($this->journal)($this->other))->not->toContain('/api/v1/sequence/next')
        ->and(($this->journal)($this->creator))->toContain('/api/v1/sequence/next');
});

test('entries written before the project was registered are hidden once it is registered private', function () {
    $this->withToken($this->creator->createToken('laptop')->plainTextToken);
    $this->getJson('api/v1/projects/resolve?origin='.urlencode('git@gitlab.cas.ai:team/later.git'))->assertOk();

    expect(($this->journal)($this->other))->toContain('/api/v1/projects/resolve');

    $this->actingAs($this->creator)->post(route('admin.projects.store'), [
        'repo_url' => 'git@gitlab.cas.ai:team/later.git', 'name' => 'Later', 'is_private' => '1',
    ])->assertSessionHasNoErrors();

    expect(($this->journal)($this->other))->not->toContain('/api/v1/projects/resolve')
        ->and(($this->journal)($this->creator))->toContain('/api/v1/projects/resolve');
});
