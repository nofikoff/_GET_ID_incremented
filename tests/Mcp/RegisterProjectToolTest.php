<?php

use App\Mcp\Servers\GetIdServer;
use App\Mcp\Tools\RegisterProjectTool;
use App\Models\KeyType;
use App\Models\Project;
use App\Models\User;

beforeEach(function () {
    $this->user = User::factory()->create();
    KeyType::factory()->create(['code' => 'ADR', 'name' => 'Architecture Decision Record']);
    KeyType::factory()->create(['code' => 'spec', 'name' => 'Specification']);

    $this->register = fn (array $arguments = []) => GetIdServer::actingAs($this->user)->tool(RegisterProjectTool::class, [
        'origin' => 'git@gitlab.cas.ai:team/sandbox.git',
        'types' => [['code' => 'ADR', 'seed_sequence' => 12], ['code' => 'spec', 'seed_sequence' => 4]],
        ...$arguments,
    ]);
});

// FR-014: the seed is counted on the client, so the description is the only place the rule reaches the model.
test('the description tells the model which types to pass and how to count the last taken numbers', function () {
    $tool = (new RegisterProjectTool)->toArray();

    expect($tool['name'])->toBe('register_project')
        ->and($tool['description'])
        ->toContain('registered: false')
        ->toContain('git remote get-url origin')
        ->toContain('ADR and spec')
        ->toContain('`docs/adr/adr-NNN-*`')
        ->toContain('`specs/NNN-*`')
        ->toContain('in ALL branches, local and origin')
        ->toContain('seed_sequence + 1')
        ->toContain('Repeating is safe')
        ->and($tool['annotations'])->toMatchArray(['idempotentHint' => true])
        ->and($tool['inputSchema']['required'])->toBe(['origin', 'types'])
        ->and($tool['inputSchema']['properties']['types']['items']['required'])->toBe(['code', 'seed_sequence'])
        ->and($tool['inputSchema']['properties']['types']['items']['properties']['seed_sequence']['type'])->toBe('integer');
});

test('a user without the administrator role registers a repository and its numbering continues', function () {
    ($this->register)()->assertOk()->assertStructuredContent([
        'project_key' => 'gitlab.cas.ai/team/sandbox',
        'registered' => true,
        'active' => true,
        'name' => 'sandbox',
        'types' => [
            ['code' => 'ADR', 'name' => 'Architecture Decision Record', 'next_number' => 13],
            ['code' => 'spec', 'name' => 'Specification', 'next_number' => 5],
        ],
        'hint' => null,
        'is_new' => true,
    ]);

    expect(Project::query()->sole()->created_by)->toBe($this->user->id);
});

test('a repeat answers is_new false and keeps the numbers first registered', function () {
    ($this->register)()->assertOk();

    ($this->register)(['types' => [['code' => 'ADR', 'seed_sequence' => 0]]])->assertOk()->assertStructuredContent(
        fn ($json) => $json->where('is_new', false)->where('types.0.next_number', 13)->etc(),
    );
});

test('arguments the endpoint refuses are a tool error', function (array $arguments, string $field) {
    ($this->register)($arguments)->assertHasErrors([$field]);

    expect(Project::query()->count())->toBe(0);
})->with([
    'no types' => [['types' => []], 'types'],
    'no last taken number' => [['types' => [['code' => 'ADR']]], 'seed_sequence'],
    'an undeclared argument' => [['key' => 'gitlab.cas.ai/team/other'], 'key'],
    // Spec 006, FR-004: privacy is switched in the console only, so the tool refuses it like any unknown argument.
    'privacy' => [['is_private' => true], 'The is private field is prohibited.'],
]);

test('an origin that is not a repository address is a tool error led by its REST code', function () {
    ($this->register)(['origin' => 'not a repository'])->assertHasErrors(['origin_unparsable: ']);
});
