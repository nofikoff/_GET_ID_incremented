<?php

namespace App\Console\Commands;

use App\Logging\ApiLogAttribution;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Part of the deploy that added api_logs.project_key: until it runs, older entries about a project made private
 * stay visible to every administrator (ADR-006). Kept out of the migration so the migration never depends on
 * application classes that will change; repeating it touches only entries still without a key.
 */
#[Signature('api-log:attribute-projects')]
#[Description('Record which project each older journal entry named')]
final class AttributeApiLogProjectsCommand extends Command
{
    public function handle(ApiLogAttribution $attribution): int
    {
        $this->info("{$attribution->attributeUnassigned()} journal entries attributed.");

        return self::SUCCESS;
    }
}
