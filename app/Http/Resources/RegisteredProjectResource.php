<?php

namespace App\Http\Resources;

use App\Domain\Project\ProjectRegistration;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The registerProject response of specs/005-self-register-project/contracts/register-project.yaml: the
 * resolution of the registered project plus is_new, 201 when this call registered it and 200 on a repeat.
 */
class RegisteredProjectResource extends ProjectResolutionResource
{
    public function __construct(private readonly ProjectRegistration $registration)
    {
        parent::__construct($registration->resolution);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [...parent::toArray($request), 'is_new' => $this->registration->isNew];
    }

    public function withResponse(Request $request, JsonResponse $response): void
    {
        $response->setStatusCode($this->registration->isNew ? Response::HTTP_CREATED : Response::HTTP_OK);
    }
}
