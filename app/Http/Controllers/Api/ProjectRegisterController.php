<?php

namespace App\Http\Controllers\Api;

use App\Actions\Registry\RegisterProject;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\RegisterProjectRequest;
use App\Http\Resources\RegisteredProjectResource;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;

class ProjectRegisterController extends Controller
{
    public function __invoke(RegisterProjectRequest $request, RegisterProject $registerProject, #[CurrentUser] User $user): RegisteredProjectResource
    {
        return new RegisteredProjectResource($registerProject(
            $user,
            $request->origin(),
            $request->name(),
            $request->description(),
            $request->types(),
        ));
    }
}
