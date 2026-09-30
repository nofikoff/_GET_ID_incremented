<?php

namespace App\Logging;

use App\Domain\Project\ProjectKey;
use App\Domain\Sequence\Exceptions\UnparsableOrigin;
use App\Models\ApiLog;
use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

/**
 * Which project key a journal entry is about, so the journal can hide a private project's entries (ADR-006).
 * Only ProjectKey can match an origin sent as-is, which is why this is PHP and not a query over the payload.
 */
final class ApiLogAttribution
{
    private const ADMIN_PATH = '#^/api/v1/admin/projects/(\d+)(?:/|$)#';

    private const FIELDS = ['project_key', 'origin', 'repo_url'];

    /**
     * From the whole input, before LogApiRequest cuts the stored payload down to its head.
     */
    public function keyForRequest(Request $request): ?string
    {
        $bound = $request->route()?->parameter('project');
        if ($bound instanceof Project) {
            return $bound->key;
        }

        return $this->choose($this->candidates($request->all()));
    }

    /**
     * For an entry already written, whose payload may be the truncated head alone.
     *
     * @param  array<array-key, mixed>|null  $payload
     */
    public function keyForEntry(string $endpoint, ?array $payload): ?string
    {
        if (preg_match(self::ADMIN_PATH, $endpoint, $path) === 1) {
            return Project::query()->whereKey((int) $path[1])->value('key');
        }

        return $this->choose($this->candidates($payload ?? []));
    }

    /**
     * Entries written before api_logs.project_key existed; run once per deploy by api-log:attribute-projects.
     *
     * @return int the number of entries given a key
     */
    public function attributeUnassigned(): int
    {
        $attributed = 0;

        ApiLog::query()->whereNull('project_key')->chunkById(500, function ($entries) use (&$attributed): void {
            foreach ($entries as $entry) {
                $key = $this->keyForEntry($entry->endpoint, $entry->payload);
                if ($key !== null) {
                    $entry->update(['project_key' => $key]);
                    $attributed++;
                }
            }
        });

        return $attributed;
    }

    /**
     * Every key the input names: REST sends the fields at the top level, MCP inside the JSON-RPC tool call, and
     * a truncated payload keeps them only as JSON text.
     *
     * @param  array<array-key, mixed>  $input
     * @return list<string>
     */
    private function candidates(array $input): array
    {
        $values = [];
        foreach ([$input, Arr::get($input, 'params.arguments')] as $source) {
            if (is_array($source)) {
                foreach (self::FIELDS as $field) {
                    $values[] = $source[$field] ?? null;
                }
            }
        }

        if (($input['truncated'] ?? false) === true && is_string($input['head'] ?? null)) {
            preg_match_all('/"(?:'.implode('|', self::FIELDS).')":("(?:[^"\\\\]|\\\\.)*")/', $input['head'], $matches);
            $values = [...$values, ...array_map(fn (string $json): mixed => json_decode($json), $matches[1])];
        }

        $keys = array_map(fn (mixed $value): ?string => is_string($value) ? $this->normalize($value) : null, $values);

        return array_values(array_unique(array_filter($keys, fn (?string $key): bool => $key !== null)));
    }

    /**
     * A decoy key next to a project's own must not make the entry public: a private project wins, then any
     * registered one — so an entry of a public project still follows it if it is made private later.
     *
     * @param  list<string>  $keys
     */
    private function choose(array $keys): ?string
    {
        if (count($keys) < 2) {
            return $keys[0] ?? null;
        }

        return Project::query()->whereIn('key', $keys)->orderByDesc('is_private')->value('key') ?? $keys[0];
    }

    private function normalize(string $origin): ?string
    {
        try {
            return ProjectKey::fromOrigin($origin)->value;
        } catch (UnparsableOrigin) {
            return null;
        }
    }
}
