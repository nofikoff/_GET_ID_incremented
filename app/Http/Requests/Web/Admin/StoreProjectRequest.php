<?php

namespace App\Http\Requests\Web\Admin;

use App\Http\Validation\ProjectRules;
use App\Models\Project;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Project::class) === true;
    }

    /**
     * is_private is the console's alone, so it stays out of the shared ProjectRules (ADR-006).
     *
     * @return array<string, list<ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            ...ProjectRules::store(),
            'is_private' => ['sometimes', 'boolean'],
        ];
    }
}
