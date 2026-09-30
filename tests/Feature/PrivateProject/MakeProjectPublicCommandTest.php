<?php

use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\Log;

// Spec 006, US4: a private project whose creator can no longer switch it back is returned by the operator.

beforeEach(function () {
    $this->creator = User::factory()->admin()->create(['deactivated_at' => now()]);
    $this->admin = User::factory()->admin()->create(['email' => 'admin@cas.ai']);
    $this->project = Project::factory()->for($this->creator, 'creator')->private()->create(['repo_url' => 'git@gitlab.cas.ai:team/secret.git']);
});

test('the command makes the project public, by key or by origin, and another administrator then sees it', function (string $key) {
    $this->artisan('project:make-public', ['key' => $key, 'admin' => 'Admin@cas.ai'])
        ->expectsOutputToContain('gitlab.cas.ai/team/secret is public.')
        ->assertSuccessful();

    expect($this->project->refresh()->is_private)->toBeFalse();
    $this->actingAs($this->admin)->get(route('admin.projects.index'))->assertSee('gitlab.cas.ai/team/secret');
})->with(['gitlab.cas.ai/team/secret', 'git@gitlab.cas.ai:team/secret.git']);

test('the change is traced to the administrator named', function () {
    Log::spy();

    $this->artisan('project:make-public', ['key' => 'gitlab.cas.ai/team/secret', 'admin' => 'admin@cas.ai'])->assertSuccessful();

    Log::shouldHaveReceived('info')->once()->with('registry change', [
        'admin_id' => $this->admin->id,
        'admin_email' => 'admin@cas.ai',
        'operation' => 'update',
        'entity' => 'project',
        'entity_id' => $this->project->id,
        'changes' => ['is_private' => [true, false]],
    ]);
});

test('a project that is already public is left as it is', function () {
    $this->project->update(['is_private' => false]);
    Log::spy();

    $this->artisan('project:make-public', ['key' => 'gitlab.cas.ai/team/secret', 'admin' => 'admin@cas.ai'])->assertSuccessful();

    Log::shouldNotHaveReceived('info');
});

test('an unknown project or administrator fails and changes nothing', function (string $key, string $admin) {
    User::factory()->create(['email' => 'member@cas.ai']);

    $this->artisan('project:make-public', ['key' => $key, 'admin' => $admin])->assertFailed();

    expect($this->project->refresh()->is_private)->toBeTrue();
})->with([
    'unknown project' => ['gitlab.cas.ai/team/unknown', 'admin@cas.ai'],
    'unparsable key' => ['not a repository', 'admin@cas.ai'],
    'unknown administrator' => ['gitlab.cas.ai/team/secret', 'nobody@cas.ai'],
    'a member, not an administrator' => ['gitlab.cas.ai/team/secret', 'member@cas.ai'],
]);
