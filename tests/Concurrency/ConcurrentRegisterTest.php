<?php

use App\Models\KeyType;
use App\Models\Project;
use App\Models\ProjectKeyType;
use App\Models\User;
use Tests\Concurrency\IssueRace;

// Spec 005, FR-009: the losers hit the unique project key after the winner commits and must answer as a repeat,
// not as an error — and must not leave a second set of pairs behind.
test('ten simultaneous registrations of one origin leave one project, one first registration and one pair per type', function () {
    $user = User::factory()->create();
    KeyType::factory()->create(['code' => 'ADR']);
    KeyType::factory()->create(['code' => 'spec']);
    $command = ['getid:register', (string) $user->id, 'git@gitlab.cas.ai:team/sandbox.git', '--type=ADR:12', '--type=spec:4'];

    $outcomes = collect(IssueRace::race(array_fill(0, 10, $command)));

    expect($outcomes->pluck('project_key')->unique()->all())->toBe(['gitlab.cas.ai/team/sandbox'])
        ->and($outcomes->where('is_new', true)->count())->toBe(1)
        ->and(Project::query()->count())->toBe(1)
        ->and(ProjectKeyType::query()->orderBy('seed_sequence')->pluck('seed_sequence')->all())->toBe([4, 12]);
});

// Found by review: each new project's pair lookup locks the same empty index gap past the last pair, so two
// registrations of different repositories deadlocked on their inserts and one answered 500.
test('ten simultaneous registrations of different origins all succeed with their own pairs', function () {
    $user = User::factory()->create();
    KeyType::factory()->create(['code' => 'ADR']);
    KeyType::factory()->create(['code' => 'spec']);
    $commands = array_map(
        fn (int $i): array => ['getid:register', (string) $user->id, "git@gitlab.cas.ai:team/repo-{$i}.git", '--type=ADR:1', '--type=spec:2'],
        range(1, 10),
    );

    $outcomes = collect(IssueRace::race($commands));

    expect($outcomes->where('is_new', true)->count())->toBe(10)
        ->and(Project::query()->count())->toBe(10)
        ->and(ProjectKeyType::query()->count())->toBe(20);
});
