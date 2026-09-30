<?php

namespace App\Http\Validation;

use App\Rules\UnregisteredOrigin;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The API and web requests both return these sets, so a rule added here holds on every transport
 * (specs/002-admin-web-console/research.md R1).
 */
final class ProjectRules
{
    // projects.description is TEXT, 65535 bytes: 16000 four-byte characters still fit.
    private const DESCRIPTION_MAX = 16000;

    /**
     * The key is never an input: it is derived from repo_url (FR-008).
     *
     * @return array<string, list<ValidationRule|string>>
     */
    public static function store(): array
    {
        return [
            'repo_url' => ['bail', 'required', 'string', 'max:2048', new UnregisteredOrigin],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:'.self::DESCRIPTION_MAX],
        ];
    }

    /**
     * No UnregisteredOrigin: a registered origin is a repeat answered with the project, not a refusal (spec 005,
     * FR-008). An unparsable one is refused by ProjectKey as origin_unparsable, as resolution refuses it.
     *
     * @return array<string, list<ValidationRule|string>>
     */
    public static function register(): array
    {
        return [
            'origin' => ['required', 'string', 'max:2048'],
            'name' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:'.self::DESCRIPTION_MAX],
            ...ProjectKeyTypeRules::seeded(),
        ];
    }

    /**
     * repo_url is not editable: the key derived from it is what clients resolve their origin to.
     *
     * @return array<string, list<string>>
     */
    public static function update(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:'.self::DESCRIPTION_MAX],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
