<?php

namespace Tests\Support;

use App\Contracts\SourceFetcher;
use App\Exceptions\SourceFetchException;
use App\Support\FetchedSource;

/**
 * Test double for {@see SourceFetcher}: returns a fixture tree + a fixed commit
 * SHA with no network access, or throws a {@see SourceFetchException} to
 * exercise the failure path. Bound in tests in place of the git fetcher.
 */
class FakeSourceFetcher implements SourceFetcher
{
    public int $calls = 0;

    public function __construct(
        public string $commitSha = 'a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6e7f8a9b0',
        public ?string $throwMessage = null,
        public ?string $path = null,
    ) {
        $this->path ??= __DIR__.'/fixtures/sample-repo';
    }

    /**
     * Return a fake FetchedSource, or throw when configured to fail.
     */
    public function fetch(string $url, ?string $ref): FetchedSource
    {
        $this->calls++;

        if ($this->throwMessage !== null) {
            throw new SourceFetchException($this->throwMessage);
        }

        return new FetchedSource(
            path: (string) $this->path,
            commitSha: $this->commitSha,
            ref: ($ref !== null && $ref !== '') ? $ref : 'main',
        );
    }

    /**
     * Build a fetcher that always fails with the given reason.
     */
    public static function failing(string $message = 'Repository not found.'): self
    {
        return new self(throwMessage: $message);
    }
}
