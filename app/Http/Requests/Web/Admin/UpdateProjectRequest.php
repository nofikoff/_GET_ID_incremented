<?php

namespace App\Http\Requests\Web\Admin;

use App\Http\Validation\ProjectRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('project')) === true;
    }

    /**
     * is_private is the console's alone, so it stays out of the shared ProjectRules (ADR-006).
     *
     * @return array<string, list<ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            ...ProjectRules::update(),
            'is_private' => [
                'sometimes',
                Rule::prohibitedIf(fn (): bool => $this->user()?->can('setPrivacy', $this->route('project')) !== true),
                'boolean',
            ],
        ];
    }
}
