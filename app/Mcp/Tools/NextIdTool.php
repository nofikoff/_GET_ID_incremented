<?php

namespace App\Mcp\Tools;

use App\Domain\Sequence\Exceptions\DomainRejection;
use App\Domain\Sequence\SequenceIssuer;
use App\Http\Requests\Api\NextSequenceRequest;
use App\Http\Resources\IssuedIdentifierResource;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

/**
 * POST /api/v1/sequence/next. Issuance is SequenceIssuer's alone (principle VI); this class only transports it.
 */
#[Name('next_id')]
#[Description('Get the next free number for a document in a get-id project. Idempotent: a repeated call with the same name returns the same number and `is_new: false`, so it is safe to retry after a failure. Take `project_key` from the `resolve_project` answer, do not build it yourself. The service issues only the number, the answer has no document name: the repository builds the name. The number is zero-padded to three digits: 43 → `docs/adr/adr-043-<slug>.md`, `specs/043-<slug>/`; a number of 1000 or more is written in full. For Spec Kit pass the number explicitly (`create-new-feature.sh --number 43`) and stop if the created directory does not start with that three-digit number.')]
#[IsIdempotent]
final class NextIdTool extends RegistryTool
{
    public function handle(Request $request, SequenceIssuer $issuer): Response|ResponseFactory
    {
        $this->validate($request, NextSequenceRequest::class);

        try {
            $issued = $issuer->issue(
                $request->string('project_key')->value(),
                $request->string('type')->value(),
                $request->string('name')->value(),
                $this->user($request),
            );
        } catch (DomainRejection $rejection) {
            return $this->refused($rejection);
        }

        return $this->result(new IssuedIdentifierResource($issued));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'project_key' => $schema->string()
                ->description('The project key from resolve_project. Do not guess it from the directory name.')
                ->required(),
            'type' => $schema->string()
                ->description('Code of a key type enabled in the project: ADR, spec, etc. The list is in the resolve_project answer.')
                ->required(),
            'name' => $schema->string()
                ->description('The document name, for example add-oauth-auth. Case and the kind of separator do not matter.')
                ->required(),
        ];
    }
}
