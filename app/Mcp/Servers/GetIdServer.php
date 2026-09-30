<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\ListIdentifiersTool;
use App\Mcp\Tools\NextIdTool;
use App\Mcp\Tools\RegisterProjectTool;
use App\Mcp\Tools\ResolveProjectTool;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

/**
 * Read, issue and self-registration. Everything else in the registry stays with the administrator (ADR-005).
 */
#[Name('get-id')]
#[Version('1.0.0')]
#[Instructions(<<<'TEXT'
    get-id issues sequential numbers for ADRs and specs so that one number never goes to two documents.

    1. Read the origin URL on your side: `git remote get-url origin`. The server has no access to your repository.
    2. Call resolve_project with that URL. Take project_key and the list of enabled types from the answer. If the answer is registered: false, register the project with the register_project tool: its description says which types to pass and how to count the last number already taken across all branches.
    3. Call next_id with that project_key, the type code and the document name. Repeating with the same name is safe: the same number comes back. The service issues only the number, the repository builds the document name: the number is zero-padded to three digits — `docs/adr/adr-043-<slug>.md`, `specs/043-<slug>/`; a number of 1000 or more is written in full. For Spec Kit pass the number explicitly and stop if the created directory does not start with that three-digit number.

    If a type is not enabled in a registered project or the project is retired, no number is issued. Pass the refusal text on to the human: a get-id administrator enables types and retires projects.

    If a call is refused with project_private, the project belongs to another person. Stop and pass the refusal text on to the human: do not register the project and do not number the document yourself.
    TEXT)]
final class GetIdServer extends Server
{
    protected array $tools = [
        ResolveProjectTool::class,
        RegisterProjectTool::class,
        NextIdTool::class,
        ListIdentifiersTool::class,
    ];
}
