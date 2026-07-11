<?php

namespace App\Contracts;

use App\Exceptions\SourceFetchException;
use App\Services\GitSourceFetcher;
use App\Support\FetchedSource;

/**
 * Fetches a Repository's source at a ref into a local working tree and pins the
 * exact commit, without executing it or installing its dependencies (ADR-0001).
 *
 * Injected (DIP) so the clone mechanism is swappable and tests never touch the
 * network. See {@see GitSourceFetcher} (default) and the test double
 * FakeSourceFetcher (Tests\Support).
 */
interface SourceFetcher
{
    /**
     * Fetch source for $url at $ref into a local directory and resolve the commit.
     *
     * MUST NOT run the code, boot it, or run `composer install` (ADR-0001).
     * SHOULD shallow-fetch source only (no history) at the given ref.
     *
     * @throws SourceFetchException on invalid URL, unknown ref, or transport failure.
     */
    public function fetch(string $url, ?string $ref): FetchedSource;
}
