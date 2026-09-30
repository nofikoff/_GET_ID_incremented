<?php

use App\Domain\Project\ProjectKey;
use App\Domain\Sequence\Exceptions\PrivateProject;
use App\Mcp\Servers\GetIdServer;
use App\Mcp\Tools\ListIdentifiersTool;
use App\Mcp\Tools\NextIdTool;
use App\Mcp\Tools\RegisterProjectTool;
use App\Mcp\Tools\ResolveProjectTool;
use App\Models\Identifier;
use App\Models\Project;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

// Spec 006, FR-011: the four tools refuse another user's private project for the same reason, in the same words, as REST.

beforeEach(function () {
    $this->creator = User::factory()->create();
    $this->other = User::factory()->create();
    $this->pair = enabledPair(
        Project::factory()->for($this->creator, 'creator')->private()->create(['repo_url' => 'git@gitlab.cas.ai:team/secret.git', 'name' => 'Secret Name']),
    );

    $this->tools = [
        'resolve_project' => [ResolveProjectTool::class, ['origin' => 'git@gitlab.cas.ai:team/secret.git']],
        'next_id' => [NextIdTool::class, ['project_key' => 'gitlab.cas.ai/team/secret', 'type' => 'ADR', 'name' => 'add-oauth']],
        'list_identifiers' => [ListIdentifiersTool::class, ['project_key' => 'gitlab.cas.ai/team/secret', 'type' => 'ADR']],
        'register_project' => [RegisterProjectTool::class, ['origin' => 'https://gitlab.cas.ai/team/secret', 'types' => [['code' => 'ADR', 'seed_sequence' => 5]]]],
    ];
    $this->message = PrivateProject::forKey(ProjectKey::fromOrigin('gitlab.cas.ai/team/secret'))->getMessage();
});

test('a tool refuses another user with the REST code and text, and changes nothing', function (string $tool) {
    [$class, $arguments] = $this->tools[$tool];

    GetIdServer::actingAs($this->other)->tool($class, $arguments)
        ->assertHasErrors(["project_private: {$this->message}"])
        ->assertDontSee('Secret Name');

    expect(Identifier::query()->count())->toBe(0)
        ->and(Project::query()->count())->toBe(1)
        ->and($this->pair->refresh())->last_sequence->toBe(0)->seed_sequence->toBe(0);
})->with(['resolve_project', 'next_id', 'list_identifiers', 'register_project']);

test('the refusal reads the same over REST', function () {
    Sanctum::actingAs($this->other);

    $this->postJson('api/v1/sequence/next', $this->tools['next_id'][1])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'project_private')
        ->assertJsonPath('message', $this->message);
});

test('the creator gets results from every tool', function (string $tool) {
    [$class, $arguments] = $this->tools[$tool];

    GetIdServer::actingAs($this->creator)->tool($class, $arguments)->assertOk()->assertHasNoErrors();
})->with(['resolve_project', 'next_id', 'list_identifiers', 'register_project']);
