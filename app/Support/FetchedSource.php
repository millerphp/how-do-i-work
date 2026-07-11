<?php

namespace App\Support;

use App\Contracts\SourceFetcher;

/**
 * The result of a {@see SourceFetcher} fetch: where the source
 * was checked out and the exact commit that pins the Analysis Run.
 */
readonly class FetchedSource
{
    public function __construct(
        /** Absolute path to the checked-out source tree (local). */
        public string $path,
        /** The exact commit that was fetched (pins the Run and the cache key). */
        public string $commitSha,
        /** The ref that was requested/resolved. */
        public string $ref,
    ) {}
}
