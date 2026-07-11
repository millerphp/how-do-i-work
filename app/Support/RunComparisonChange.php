<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;

/**
 * A single "changed" entry in a {@see RunComparison}: one Code Map row that
 * exists in both the base and head Run under the same matching `key`, but whose
 * compared attributes differ. Both sides are retained so callers can render a
 * before/after view.
 *
 * @template TModel of Model
 */
readonly class RunComparisonChange
{
    /**
     * @param  TModel  $base  the row as it stood in the base Run
     * @param  TModel  $head  the row as it stands in the head Run
     */
    public function __construct(
        public string $key,
        public Model $base,
        public Model $head,
    ) {}
}
