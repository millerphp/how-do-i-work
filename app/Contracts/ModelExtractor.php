<?php

namespace App\Contracts;

use App\Enums\Framework;
use App\Models\AnalyzedModel;
use App\Support\ExtractionContext;

/**
 * Turns a resolved Code Map into the Repository's data {@see AnalyzedModel}s for
 * one framework (ADR-0007). The registry runs every registered extractor whose
 * {@see Framework()} the detector found.
 */
interface ModelExtractor
{
    /** The framework this extractor handles. */
    public function framework(): Framework;

    /**
     * Build (unsaved) Models for the Run — empty when none are found. The
     * registry persists them.
     *
     * @return list<AnalyzedModel>
     */
    public function extract(ExtractionContext $context): array;
}
