<?php

namespace App\Domain\Project;

/**
 * The project an origin is registered as, and whether this call registered it (spec 005, FR-007).
 */
final readonly class ProjectRegistration
{
    public function __construct(
        public ProjectResolution $resolution,
        public bool $isNew,
    ) {}
}
