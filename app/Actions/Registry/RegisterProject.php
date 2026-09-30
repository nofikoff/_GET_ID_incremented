<?php

namespace App\Actions\Registry;

use App\Domain\Project\EnabledKeyTypes;
use App\Domain\Project\ProjectDirectory;
use App\Domain\Project\ProjectKey;
use App\Domain\Project\ProjectRegistration;
use App\Domain\Project\ProjectResolver;
use App\Domain\Project\RetiredKeyType;
use App\Domain\Sequence\Exceptions\PrivateProject;
use App\Domain\Sequence\Exceptions\UnparsableOrigin;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Self-registration (spec 005, ADR-005), shared by REST and MCP. A registered key is answered as it stands and
 * never changed: seeds, pairs and retirement after registration are the administrator's.
 */
final class RegisterProject
{
    public function __construct(
        private readonly CreateProject $createProject,
        private readonly EnabledKeyTypes $enabledKeyTypes,
        private readonly RegistryChangeLog $changeLog,
        private readonly ProjectResolver $resolver,
        private readonly ProjectDirectory $projects,
    ) {}

    /**
     * @param  list<array{code: string, seed_sequence: int}>  $types  validated by ProjectKeyTypeRules::seeded()
     *
     * @throws UnparsableOrigin
     * @throws PrivateProject
     * @throws ValidationException when a type was retired between validation and the write
     */
    public function __invoke(User $actor, string $origin, ?string $name, ?string $description, array $types): ProjectRegistration
    {
        $key = ProjectKey::fromOrigin($origin);

        // Another user's private project is refused here, neither returned nor registered a second time (ADR-006).
        if ($this->projects->find($key, $actor) !== null) {
            return $this->registration($key, $actor, isNew: false);
        }

        try {
            // One transaction: a pair refused by replace() takes the project down with it (FR-004).
            DB::transaction(function () use ($actor, $origin, $name, $description, $types, $key): void {
                $project = ($this->createProject)($actor, [
                    'repo_url' => $origin,
                    'name' => $name ?? Str::afterLast($key->value, '/'),
                    'description' => $description,
                ]);

                $this->changeLog->keyTypesSet($actor, $project, fn (): Collection => $this->enabledKeyTypes->replace($project, $types));
            });
        } catch (UniqueConstraintViolationException) {
            // A concurrent registration of the same key committed first; its project is the answer (FR-009,
            // specs/005-self-register-project/research.md R4). Caught outside the transaction, which is rolled back by now.
            return $this->registration($key, $actor, isNew: false);
        } catch (RetiredKeyType $refused) {
            // Worded as EnableableKeyType words it, so a type retired after validation reads like one retired before.
            throw ValidationException::withMessages(["types.{$refused->position}.code" => $refused->getMessage()]);
        }

        return $this->registration($key, $actor, isNew: true);
    }

    private function registration(ProjectKey $key, User $actor, bool $isNew): ProjectRegistration
    {
        return new ProjectRegistration($this->resolver->resolve($key->value, $actor), $isNew);
    }
}
