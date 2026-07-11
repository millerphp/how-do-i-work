<?php

namespace App\Support;

/**
 * Allocates safe, unique Mermaid node identifiers (`n1`, `n2`, …) for arbitrary
 * keys such as a Symbol's primary key or fully-qualified name.
 *
 * Mermaid node ids must be simple tokens, so a FQN like `App\Models\User` can
 * never be an id directly. This maps each distinct key to a stable generated id
 * for the lifetime of one diagram, letting the display name live in the (quoted,
 * escaped) label instead.
 */
final class MermaidNodeIds
{
    /** @var array<string, string> */
    private array $ids = [];

    private int $next = 0;

    /**
     * The generated id for a key, minted on first request and reused thereafter.
     */
    public function for(string $key): string
    {
        return $this->ids[$key] ??= 'n'.(++$this->next);
    }

    /**
     * Whether an id has already been minted for the key.
     */
    public function has(string $key): bool
    {
        return isset($this->ids[$key]);
    }
}
