<?php

namespace App\Contracts;

use App\Enums\Framework;
use App\Models\Endpoint;
use App\Support\ExtractionContext;

/**
 * Turns a resolved Code Map into the Repository's HTTP {@see Endpoint}s for one
 * framework (ADR-0007). The registry runs every registered extractor whose
 * {@see Framework()} the detector found.
 */
interface EndpointExtractor
{
    /** The framework this extractor handles. */
    public function framework(): Framework;

    /**
     * Build (unsaved) Endpoints for the Run — empty when none are found. The
     * registry persists them.
     *
     * @return list<Endpoint>
     */
    public function extract(ExtractionContext $context): array;
}
