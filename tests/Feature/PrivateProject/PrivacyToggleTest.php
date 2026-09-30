<?php

use App\Models\Project;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

// Spec 006, US1: the creator alone switches privacy, in the web console only, and is told what it does.

beforeEach(function () {
    $this->creator = User::factory()->admin()->create();
    $this->other = User::factory()->admin()->create();
    $this->actingAs($this->creator);

    $this->update = fn (Project $project, array $input) => $this->from(route('admin.projects.show', $project))
        ->patch(route('admin.projects.update', $project), $input);
});

test('a project is created private from the form, and public when the box is left unchecked', function (array $input, bool $private) {
    $this->post(route('admin.projects.store'), ['repo_url' => 'git@gitlab.cas.ai:team/backend.git', 'name' => 'Backend', ...$input])
        ->assertSessionHasNoErrors();

    expect(Project::query()->sole())->is_private->toBe($private)->created_by->toBe($this->creator->id);
})->with([
    'checked' => [['is_private' => '1'], true],
    'unchecked' => [['is_private' => '0'], false],
    'absent' => [[], false],
]);

test('the creator makes the project private and public again', function () {
    $project = Project::factory()->for($this->creator, 'creator')->create();

    ($this->update)($project, ['is_private' => '1'])->assertRedirect(route('admin.projects.show', $project))->assertSessionHasNoErrors();
    expect($project->refresh()->is_private)->toBeTrue();

    ($this->update)($project, ['is_private' => '0'])->assertSessionHasNoErrors();
    expect($project->refresh()->is_private)->toBeFalse();
});

test('another administrator cannot switch privacy, and the refusal is under the field', function () {
    $project = Project::factory()->for($this->creator, 'creator')->create();

    $this->actingAs($this->other);
    ($this->update)($project, ['is_private' => '1'])
        ->assertRedirect(route('admin.projects.show', $project))
        ->assertSessionHasErrors('is_private');

    expect($project->refresh()->is_private)->toBeFalse();
});

test('another administrator still manages a public project', function () {
    $project = Project::factory()->for($this->creator, 'creator')->create(['name' => 'Backend']);

    $this->actingAs($this->other);
    ($this->update)($project, ['name' => 'Backend API'])->assertSessionHasNoErrors();

    expect($project->refresh()->name)->toBe('Backend API');
});

test('the switch and its hint are on the creator\'s own project page and on the create form', function () {
    $project = Project::factory()->for($this->creator, 'creator')->create();

    $this->get(route('admin.projects.show', $project))
        ->assertOk()
        ->assertSee('name="is_private" value="1"', false)
        ->assertSee('Make private')
        ->assertSee('role="tooltip"', false)
        ->assertSeeInOrder([
            'shown only to the person who created the project',
            'hidden from every other administrator',
            'project_private',
        ]);

    $this->get(route('admin.projects.create'))
        ->assertOk()
        ->assertSee('type="checkbox" name="is_private"', false)
        ->assertSee('shown only to the person who created the project');
});

test('another administrator\'s page of a public project carries neither the switch nor the hint', function () {
    $project = Project::factory()->for($this->creator, 'creator')->create();

    $this->actingAs($this->other)
        ->get(route('admin.projects.show', $project))
        ->assertOk()
        ->assertDontSee('name="is_private"', false)
        ->assertDontSee('role="tooltip"', false);
});

test('a private project is marked for its creator in the list and on the page, a public one is not', function () {
    $private = Project::factory()->for($this->creator, 'creator')->private()->create(['repo_url' => 'git@gitlab.cas.ai:team/secret.git']);
    $public = Project::factory()->for($this->creator, 'creator')->create(['repo_url' => 'git@gitlab.cas.ai:team/open.git']);

    $list = $this->get(route('admin.projects.index'))->assertOk()->getContent();
    expect(substr_count($list, '<span class="badge">private</span>'))->toBe(1);

    $this->get(route('admin.projects.show', $private))->assertSee('<span class="badge">private</span>', false)->assertSee('Make public');
    $this->get(route('admin.projects.show', $public))->assertDontSee('<span class="badge">private</span>', false);
});

// FR-004: privacy is the console's; REST neither takes the field nor gives it.
test('REST refuses is_private as an unknown field and never returns it', function () {
    Sanctum::actingAs($this->creator);
    $project = Project::factory()->for($this->creator, 'creator')->private()->create();

    $this->postJson('api/v1/admin/projects', ['repo_url' => 'git@gitlab.cas.ai:team/new.git', 'name' => 'New', 'is_private' => true])
        ->assertStatus(422)->assertJsonValidationErrors('is_private');
    $this->patchJson("api/v1/admin/projects/{$project->id}", ['is_private' => false])
        ->assertStatus(422)->assertJsonValidationErrors('is_private');

    expect($project->refresh()->is_private)->toBeTrue()
        ->and(Project::query()->count())->toBe(1);

    $this->patchJson("api/v1/admin/projects/{$project->id}", ['name' => 'Renamed'])->assertOk()->assertJsonMissingPath('is_private');
    $this->getJson('api/v1/admin/projects')->assertOk()->assertDontSee('is_private');
});
