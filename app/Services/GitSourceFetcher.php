<?php

namespace App\Services;

use App\Contracts\SourceFetcher;
use App\Exceptions\SourceFetchException;
use App\Support\FetchedSource;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

/**
 * Fetches source with a shallow `git clone --depth 1` at the ref (OQ-3), source
 * only. Never runs the code, autoloads it, or installs its dependencies
 * (ADR-0001) — it clones files and resolves the commit with git, nothing more.
 *
 * The checkout is left on disk under `storage/app/private/source-fetches/` for
 * the downstream reading stage (M4); cleanup is handled by a later milestone.
 * Public repositories only for now (OQ-9).
 */
class GitSourceFetcher implements SourceFetcher
{
    /**
     * Fetch $url at $ref into a fresh per-run working directory and pin the commit.
     */
    public function fetch(string $url, ?string $ref): FetchedSource
    {
        $this->assertGitHubUrl($url);

        $workingDir = storage_path('app/private/source-fetches/'.Str::uuid()->toString());

        $clone = ['git', 'clone', '--depth', '1', '--single-branch'];

        if ($ref !== null && $ref !== '') {
            $clone[] = '--branch';
            $clone[] = $ref;
        }

        $clone[] = $url;
        $clone[] = $workingDir;

        $result = Process::timeout(300)->run($clone);

        if ($result->failed()) {
            throw new SourceFetchException(
                $this->readableReason($url, $ref, trim($result->errorOutput()) ?: trim($result->output())),
            );
        }

        $revParse = Process::path($workingDir)->run(['git', 'rev-parse', 'HEAD']);

        if ($revParse->failed()) {
            throw new SourceFetchException(
                "Could not resolve the commit for {$url}: ".trim($revParse->errorOutput()),
            );
        }

        return new FetchedSource(
            path: $workingDir,
            commitSha: trim($revParse->output()),
            ref: ($ref !== null && $ref !== '') ? $ref : 'HEAD',
        );
    }

    /**
     * Reject anything that is not a well-formed public GitHub repository URL.
     */
    protected function assertGitHubUrl(string $url): void
    {
        $host = mb_strtolower((string) parse_url($url, PHP_URL_HOST));

        if (! in_array($host, ['github.com', 'www.github.com'], true)) {
            throw new SourceFetchException("Not a GitHub repository URL: {$url}");
        }
    }

    /**
     * Turn raw git output into a human-readable failure reason.
     */
    protected function readableReason(string $url, ?string $ref, string $gitOutput): string
    {
        $target = ($ref !== null && $ref !== '') ? "{$url} at ref '{$ref}'" : $url;

        return "Could not fetch {$target}. ".($gitOutput !== '' ? $gitOutput : 'git clone failed.');
    }
}
