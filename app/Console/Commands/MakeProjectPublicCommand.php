<?php

namespace App\Console\Commands;

use App\Actions\Registry\UpdateProject;
use App\Domain\Project\ProjectKey;
use App\Domain\Sequence\Exceptions\UnparsableOrigin;
use App\Models\Project;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * The way out when the creator of a private project can no longer switch it back: deactivated, or no longer an
 * administrator (ADR-006). Nobody else sees the project, so the console cannot do it.
 */
#[Signature('project:make-public
    {key : Project key or repository origin}
    {admin : Email of the administrator the change is traced to}')]
#[Description('Make a private project visible to everyone again')]
final class MakeProjectPublicCommand extends Command
{
    public function handle(UpdateProject $updateProject): int
    {
        try {
            $key = ProjectKey::fromOrigin((string) $this->argument('key'));
        } catch (UnparsableOrigin $unparsable) {
            $this->error($unparsable->getMessage());

            return self::FAILURE;
        }

        $project = Project::query()->where('key', $key->value)->first();
        if ($project === null) {
            $this->error("No project is registered as {$key}.");

            return self::FAILURE;
        }

        // Sign-in stores addresses lower-cased.
        $email = Str::lower((string) $this->argument('admin'));
        $admin = User::query()->active()->where('email', $email)->first();
        if ($admin === null || ! $admin->isAdmin()) {
            $this->error("No active administrator signs in as {$email}.");

            return self::FAILURE;
        }

        $updateProject($admin, $project, ['is_private' => false]);

        $this->info("{$project->key} is public.");

        return self::SUCCESS;
    }
}
