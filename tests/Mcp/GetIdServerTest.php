<?php

use App\Models\User;

beforeEach(function () {
    $this->withToken(User::factory()->create()->createToken('laptop')->plainTextToken);
});

test('the server introduces itself and tells the model to resolve the project first', function () {
    $result = $this->mcp('initialize', ['protocolVersion' => '2025-06-18', 'capabilities' => (object) [], 'clientInfo' => ['name' => 'test', 'version' => '1']])
        ->assertOk()
        ->json('result');

    expect($result['serverInfo']['name'])->toBe('get-id')
        ->and($result['instructions'])->toContain('resolve_project')->toContain('git remote get-url origin');
});

// Spec 004, FR-004: the instructions reach every connected assistant, so they carry the naming convention too.
test('the instructions say only the number is issued and the repository builds the three-digit name', function () {
    $instructions = $this->mcp('initialize', ['protocolVersion' => '2025-06-18', 'capabilities' => (object) [], 'clientInfo' => ['name' => 'test', 'version' => '1']])
        ->assertOk()
        ->json('result.instructions');

    expect($instructions)
        ->toContain('The service issues only the number, the repository builds the document name')
        ->toContain('zero-padded to three digits')
        ->toContain('`docs/adr/adr-043-<slug>.md`, `specs/043-<slug>/`')
        ->toContain('a number of 1000 or more is written in full')
        ->toContain('For Spec Kit pass the number explicitly')
        ->toContain('Repeating with the same name is safe');
});

// ADR-005: self-registration is the one registry change on this surface; the rest stays with the administrator.
test('the server offers exactly the four registry tools', function () {
    $names = collect($this->mcp('tools/list')->assertOk()->json('result.tools'))->pluck('name')->sort()->values()->all();

    expect($names)->toBe(['list_identifiers', 'next_id', 'register_project', 'resolve_project']);
});

// Spec 005, FR-015: an unregistered project is registered by the assistant; a disabled type still needs a person.
test('the instructions send an unregistered project to register_project and a disabled type to the administrator', function () {
    $instructions = $this->mcp('initialize', ['protocolVersion' => '2025-06-18', 'capabilities' => (object) [], 'clientInfo' => ['name' => 'test', 'version' => '1']])
        ->assertOk()
        ->json('result.instructions');

    expect($instructions)
        ->toContain('If the answer is registered: false, register the project with the register_project tool')
        ->toContain('a get-id administrator enables types and retires projects')
        ->not->toContain('creates projects');
});

// Spec 006, FR-018: a private project is another person's; the assistant must not try to register it.
test('the instructions stop the assistant at project_private', function () {
    $instructions = $this->mcp('initialize', ['protocolVersion' => '2025-06-18', 'capabilities' => (object) [], 'clientInfo' => ['name' => 'test', 'version' => '1']])
        ->assertOk()
        ->json('result.instructions');

    expect($instructions)
        ->toContain('refused with project_private')
        ->toContain('do not register the project and do not number the document yourself');
});
