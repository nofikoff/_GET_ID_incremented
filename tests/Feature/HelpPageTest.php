<?php

use App\Models\User;

// FR-020: any signed-in employee can read how to connect Claude Code to the MCP server.

test('a guest is sent to sign in instead of the help page', function () {
    $this->get(route('help'))->assertRedirect(route('login'));
});

test('a member sees the connect command with the app\'s MCP URL and --scope user', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('help'))
        ->assertOk()
        ->assertSee('claude mcp add --scope user --transport http get-id '.url('/mcp'), false)
        ->assertSee('claude mcp list', false)
        ->assertSee(route('tokens.index'))
        ->assertSee('resolve_project')
        ->assertSee('next_id')
        ->assertSee('list_identifiers')
        ->assertSee('register_project');
});

test('the page gives a CLAUDE.md block that routes ADR and spec numbering through get-id', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('help'))
        ->assertOk()
        ->assertSee('## Document numbers (ADR, specs)', false)
        ->assertSee('never derived from listing `docs/adr/` or `specs/`', false)
        ->assertSee('create-new-feature.sh --number &lt;sequence_number&gt; --short-name &lt;slug&gt;', false)
        ->assertSee('ask a get-id admin at '.route('admin.projects.index'), false)
        ->assertSee('released only by a get-id admin', false)
        ->assertSee('Only the last issued number of the type in the project can be deleted', false);
});

// Spec 006, FR-018.
test('the CLAUDE.md block stops the assistant at a private project instead of sending it to register', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('help'))
        ->assertOk()
        ->assertSee('`project_private`: the project is private and belongs to another person. Stop and tell the user to ask the project owner. Do not register the project', false);
});

// Spec 005, FR-015: an unregistered project is the assistant's to register, with the seed counted over every branch.
test('the CLAUDE.md block has the assistant register an unregistered project with the last numbers taken', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('help'))
        ->assertOk()
        ->assertSee('register the project yourself with `register_project`', false)
        ->assertSee('`types` for `ADR` and `spec`', false)
        ->assertSee('across all local and origin branches (0 if there are none)', false)
        ->assertDontSee('ask an admin to register the project', false);
});

// Spec 004, FR-004: the document name is the repository's convention, so the block states it instead of a service field.
test('the CLAUDE.md block has the repository build the name from the bare number, zero-padded to three digits', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('help'))
        ->assertOk()
        ->assertSee('The service issues only the number (`sequence_number`), never a document name', false)
        ->assertSee('Zero-pad it to three digits', false)
        ->assertSee('`docs/adr/adr-043-&lt;slug&gt;.md`, `specs/043-&lt;slug&gt;/`', false)
        ->assertSee('if the created directory does not start with the issued three-digit number, stop', false)
        ->assertDontSee('formatted_id', false);
});

// The note sits inside the section, so a verbatim paste still carries it to the agent that reads CLAUDE.md.
test('the CLAUDE.md block tells the agent to adapt the draft and remove the repository\'s old numbering rules', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('help'))
        ->assertOk()
        ->assertSeeInOrder([
            '<pre>## Document numbers (ADR, specs)',
            '&gt; Note to the agent: this section is a demo draft copied from the get-id help page, not a finished rule',
            'instead of keeping it verbatim',
            'find and remove every other rule that numbers ADRs or specs another way',
            'then delete this note',
            'ADR and spec numbers are issued by the get-id service',
        ], false);
});

test('the help link is offered to every signed-in employee, not only administrators', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('tokens.index'))->assertSee(route('help'));
});
