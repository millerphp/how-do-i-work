<?php

namespace App\Exceptions;

use App\Contracts\SourceFetcher;
use RuntimeException;

/**
 * Thrown when a {@see SourceFetcher} cannot fetch a Repository's
 * source: bad URL, unknown ref, or a network/permission failure. Its message is
 * human-readable and is surfaced verbatim in the failed Analysis Run's `error`.
 */
class SourceFetchException extends RuntimeException {}
