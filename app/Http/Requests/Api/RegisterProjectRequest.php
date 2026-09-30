<?php

namespace App\Http\Requests\Api;

use App\Http\Validation\ProjectRules;
use App\Models\Project;
use Illuminate\Contracts\Validation\ValidationRule;

class RegisterProjectRequest extends ClosedBodyRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('register', Project::class) === true;
    }

    /**
     * @return array<string, list<ValidationRule|string>>
     */
    public function rules(): array
    {
        return ProjectRules::register();
    }

    public function origin(): string
    {
        return (string) $this->validated('origin');
    }

    public function name(): ?string
    {
        $name = $this->validated('name');

        return is_string($name) ? $name : null;
    }

    public function description(): ?string
    {
        $description = $this->validated('description');

        return is_string($description) ? $description : null;
    }

    /**
     * @return list<array{code: string, seed_sequence: int}>
     */
    public function types(): array
    {
        return array_map(fn (array $type): array => [
            'code' => (string) $type['code'],
            'seed_sequence' => (int) $type['seed_sequence'],
        ], array_values($this->validated('types')));
    }
}
