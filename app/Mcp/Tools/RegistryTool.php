<?php

namespace App\Mcp\Tools;

use App\Domain\Sequence\Exceptions\DomainRejection;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;

/**
 * What a tool shares with its REST endpoint besides the domain service: the endpoint's FormRequest, its
 * serializer and its refusal code, so both transports answer one input the same way (FR-024).
 */
abstract class RegistryTool extends Tool
{
    /**
     * Runs the endpoint's FormRequest with the arguments as its body and the caller as its user, so the rules,
     * authorize() and the request's own checks (a closed body, a minimum field count) answer exactly as over HTTP.
     *
     * @template TRequest of FormRequest
     *
     * @param  class-string<TRequest>  $endpoint
     * @return TRequest validated, for the accessors that shape its input
     *
     * @throws ValidationException
     * @throws AuthorizationException
     */
    protected function validate(Request $request, string $endpoint): FormRequest
    {
        // The HTTP kernel trims every string input at any depth (TrimStrings); MCP arguments arrive in the raw JSON-RPC body and skip it.
        $request->merge(self::trimmed($request->all()));

        $form = $endpoint::create('/', 'POST', $request->all())
            ->setContainer(app())
            ->setRedirector(app(Redirector::class))
            ->setUserResolver(fn (): mixed => $request->user());
        $form->validateResolved();

        return $form;
    }

    /**
     * @param  array<array-key, mixed>  $input
     * @return array<array-key, mixed>
     */
    private static function trimmed(array $input): array
    {
        return array_map(fn (mixed $value): mixed => match (true) {
            is_string($value) => Str::trim($value),
            is_array($value) => self::trimmed($value),
            default => $value,
        }, $input);
    }

    /**
     * The token's user; null only if /mcp ever leaves auth:sanctum, which the domain then reads as "no user".
     */
    protected function user(Request $request): ?User
    {
        $user = $request->user();

        return $user instanceof User ? $user : null;
    }

    protected function result(JsonResource $resource): ResponseFactory
    {
        return Response::structured($resource->resolve());
    }

    /**
     * Led by DomainError.error.code, so a client branches on the code while the model reads the rest.
     */
    protected function refused(DomainRejection $rejection): Response
    {
        return Response::error("{$rejection->errorCode()}: {$rejection->getMessage()}");
    }
}
