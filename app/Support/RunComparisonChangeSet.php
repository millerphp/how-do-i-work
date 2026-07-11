<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;

/**
 * The added / removed / changed rows for one dimension of a {@see RunComparison}
 * (Symbols, Endpoints, or Models). "added" rows exist only in the head Run,
 * "removed" rows only in the base Run, and "changed" rows exist in both but
 * differ (see {@see RunComparisonChange}).
 *
 * @template TModel of Model
 */
readonly class RunComparisonChangeSet
{
    /**
     * @param  list<TModel>  $added  rows present in head but not base
     * @param  list<TModel>  $removed  rows present in base but not head
     * @param  list<RunComparisonChange<TModel>>  $changed  rows present in both that differ
     */
    public function __construct(
        public array $added,
        public array $removed,
        public array $changed,
    ) {}

    /**
     * Whether this dimension has no differences at all.
     */
    public function isEmpty(): bool
    {
        return $this->added === []
            && $this->removed === []
            && $this->changed === [];
    }
}
