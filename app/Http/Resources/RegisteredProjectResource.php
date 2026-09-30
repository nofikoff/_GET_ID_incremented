<?php

namespace App\Http\Resources;

use App\Domain\Project\ProjectRegistration;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 201 only when this call registered the project: a repeat is a 200, so the status alone tells a client which.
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
