<?php

use App\Models\ApiLog;
use App\Models\Project;

// Spec 006, research.md R6: entries written before api_logs.project_key existed get it from the deploy command.

test('older entries get the key their stored request named, and the rest stay without one', function () {
    Project::factory()->create(['repo_url' => 'git@gitlab.cas.ai:team/backend.git']);
    $legacy = Project::factory()->inactive()->create(['repo_url' => 'git@gitlab.cas.ai:team/legacy.git']);

    $entries = [
        'rest key' => ApiLog::factory()->create(['payload' => ['project_key' => 'gitlab.cas.ai/team/backend', 'type' => 'ADR']]),
        'rest origin' => ApiLog::factory()->create(['endpoint' => '/api/v1/projects/resolve', 'payload' => ['origin' => 'ssh://git@GitLab.cas.ai:2222/Team/Backend.git']]),
        'admin store' => ApiLog::factory()->create(['endpoint' => '/api/v1/admin/projects', 'payload' => ['repo_url' => 'https://gitlab.cas.ai/team/legacy', 'name' => 'Legacy']]),
        'admin path' => ApiLog::factory()->create(['method' => 'PUT', 'endpoint' => "/api/v1/admin/projects/{$legacy->id}/key-types", 'payload' => ['types' => []]]),
        'mcp' => ApiLog::factory()->create(['endpoint' => '/mcp', 'payload' => [
            'jsonrpc' => '2.0', 'method' => 'tools/call', 'params' => ['name' => 'next_id', 'arguments' => ['project_key' => 'gitlab.cas.ai/team/backend']],
        ]]),
        'truncated' => ApiLog::factory()->create(['payload' => [
            'truncated' => true, 'bytes' => 9000, 'head' => '{"name":"a","project_key":"gitlab.cas.ai/team/backend","type":"ADR","name":"long',
        ]]),
        'unregistered' => ApiLog::factory()->create(['payload' => ['project_key' => 'gitlab.cas.ai/team/unknown']]),
        'unparsable' => ApiLog::factory()->create(['payload' => ['origin' => 'not a repository']]),
        'no payload' => ApiLog::factory()->create(['endpoint' => '/api/v1/admin/key-types', 'payload' => null]),
        'missing id' => ApiLog::factory()->create(['endpoint' => '/api/v1/admin/projects/999999', 'payload' => ['name' => 'x']]),
    ];

    $this->artisan('api-log:attribute-projects')->expectsOutputToContain('7 journal entries attributed.')->assertSuccessful();

    expect(collect($entries)->map(fn (ApiLog $entry): ?string => $entry->refresh()->project_key)->all())->toBe([
        'rest key' => 'gitlab.cas.ai/team/backend',
        'rest origin' => 'gitlab.cas.ai/team/backend',
        'admin store' => 'gitlab.cas.ai/team/legacy',
        'admin path' => 'gitlab.cas.ai/team/legacy',
        'mcp' => 'gitlab.cas.ai/team/backend',
        'truncated' => 'gitlab.cas.ai/team/backend',
        'unregistered' => 'gitlab.cas.ai/team/unknown',
        'unparsable' => null,
        'no payload' => null,
        'missing id' => null,
    ]);
});

test('a second run leaves attributed entries as they are', function () {
    $entry = ApiLog::factory()->create(['project_key' => 'gitlab.cas.ai/team/other', 'payload' => ['project_key' => 'gitlab.cas.ai/team/backend']]);

    $this->artisan('api-log:attribute-projects')->expectsOutputToContain('0 journal entries attributed.')->assertSuccessful();

    expect($entry->refresh()->project_key)->toBe('gitlab.cas.ai/team/other');
});
