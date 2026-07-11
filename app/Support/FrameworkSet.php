<?php

namespace App\Support;

use App\Contracts\FrameworkDetector;
use App\Enums\Framework;

/**
 * The set of {@see Framework}s a {@see FrameworkDetector} found in
 * a Repository. The extraction registry runs every registered extractor whose
 * {@see Framework} is present here (ADR-0007).
 */
readonly class FrameworkSet
{
    /**
     * @param  list<Framework>  $frameworks
     */
    public function __construct(public array $frameworks) {}

    /**
     * Build a set from the given frameworks (deduplicated).
     */
    public static function of(Framework ...$frameworks): self
    {
        return new self(array_values(array_unique($frameworks, SORT_REGULAR)));
    }

    /**
     * The empty set — no supported framework was detected.
     */
    public static function none(): self
    {
        return new self([]);
    }

    /**
     * Whether the given framework was detected.
     */
    public function has(Framework $framework): bool
    {
        return in_array($framework, $this->frameworks, true);
    }

    /**
     * Whether no supported framework was detected.
     */
    public function isEmpty(): bool
    {
        return $this->frameworks === [];
    }
}
