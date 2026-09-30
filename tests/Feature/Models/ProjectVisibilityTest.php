<?php

use App\Models\Project;
use App\Models\User;

// Spec 006, FR-002: one rule — the project is public or the user created it — behind every surface.

test('a public project is visible to everyone, a private one to its creator only', function (bool $private, string $viewer, bool $visible) {
    $creator = User::factory()->create();
    $project = Project::factory()->for($creator, 'creator')->create(['is_private' => $private]);
    $user = match ($viewer) {
        'creator' => $creator,
        'another' => User::factory()->admin()->create(),
        'nobody' => null,
    };

    expect($project->isVisibleTo($user))->toBe($visible)
        ->and(Project::query()->visibleTo($user)->whereKey($project)->exists())->toBe($visible);
})->with([
    'public, creator' => [false, 'creator', true],
    'public, another administrator' => [false, 'another', true],
    'public, no user' => [false, 'nobody', true],
    'private, creator' => [true, 'creator', true],
    'private, another administrator' => [true, 'another', false],
    'private, no user' => [true, 'nobody', false],
]);

test('the scope composes with other conditions without widening them', function () {
    $creator = User::factory()->create();
    Project::factory()->for($creator, 'creator')->private()->inactive()->create();

    expect(Project::query()->active()->visibleTo($creator)->count())->toBe(0)
        ->and(Project::query()->visibleTo($creator)->active()->count())->toBe(0);
});

test('a new project is public', function () {
    expect(Project::factory()->create()->refresh()->is_private)->toBeFalse()
        ->and((new Project)->is_private)->toBeFalse();
});
