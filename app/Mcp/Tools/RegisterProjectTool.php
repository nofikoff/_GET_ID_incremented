<?php

namespace App\Mcp\Tools;

use App\Actions\Registry\RegisterProject;
use App\Domain\Sequence\Exceptions\DomainRejection;
use App\Http\Requests\Api\RegisterProjectRequest;
use App\Http\Resources\RegisteredProjectResource;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

/**
 * POST /api/v1/projects/register. The description is specs/005-self-register-project/contracts/mcp-register-project.md
 * verbatim: the seed is counted on the client, so this text is the only place the counting rule reaches the model.
 */
#[Name('register_project')]
#[Description('Register the current repository\'s project in get-id and enable document types in it. Call it when resolve_project answered registered: false. origin is the output of `git remote get-url origin`, as is. Pass types with ADR and spec; seed_sequence of each is the last number already taken: the maximum over `docs/adr/adr-NNN-*` (for ADR) and `specs/NNN-*` (for spec) in ALL branches, local and origin — `git fetch`, then `git ls-tree -r --name-only` for every branch from `git for-each-ref --format=\'%(refname)\' refs/heads refs/remotes/origin` — not only in the current one; 0 if there are no documents. The next issued number will be seed_sequence + 1. Repeating is safe: a registered project is returned as is with `is_new: false`, the types and numbers sent are ignored — only an administrator can change them.')]
#[IsIdempotent]
final class RegisterProjectTool extends RegistryTool
{
    public function handle(Request $request, RegisterProject $registerProject): Response|ResponseFactory
    {
        $form = $this->validate($request, RegisterProjectRequest::class);
        // A registration records its creator, so unlike the read tools it has no "no user" reading to fall back to.
        $user = $this->user($request) ?? throw new AuthenticationException;

        try {
            $registration = $registerProject($user, $form->origin(), $form->name(), $form->description(), $form->types());
        } catch (DomainRejection $rejection) {
            return $this->refused($rejection);
        }

        return $this->result(new RegisteredProjectResource($registration));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'origin' => $schema->string()
                ->description('The output of `git remote get-url origin`, as is. SSH and HTTPS forms are accepted.')
                ->required(),
            'types' => $schema->array()
                ->description('Types to enable in the project, each with the last number taken. Not empty.')
                ->min(1)
                ->items($schema->object([
                    'code' => $schema->string()->description('Type code: ADR, spec.')->required(),
                    'seed_sequence' => $schema->integer()
                        ->description('The last number already taken; 0 if there are no documents. The next issued one is seed_sequence + 1.')
                        ->min(0)
                        ->max(4294967295)
                        ->required(),
                ])->withoutAdditionalProperties())
                ->required(),
            'name' => $schema->string()->description('Project name; defaults to the last segment of the key.'),
            'description' => $schema->string()->description('Project description.'),
        ];
    }
}
