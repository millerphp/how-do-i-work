<?php

namespace App\Support;

use App\Services\TypeInference;

/**
 * An immutable set of candidate fully-qualified type names inferred for an
 * expression (the output of {@see TypeInference}). Zero candidates
 * means the type was not statically inferable (ADR-0004/0001).
 */
readonly class TypeSet
{
    /**
     * @param  list<string>  $types
     */
    private function __construct(public array $types) {}

    /**
     * Build a set from candidate type strings, dropping blanks and duplicates.
     *
     * @param  list<string>  $types
     */
    public static function of(array $types): self
    {
        return new self(array_values(array_unique(array_filter(
            $types,
            static fn (string $type): bool => $type !== '',
        ))));
    }

    /**
     * The empty set — used when an expression's type cannot be inferred.
     */
    public static function empty(): self
    {
        return new self([]);
    }

    public function isEmpty(): bool
    {
        return $this->types === [];
    }

    /**
     * @return list<string>
     */
    public function all(): array
    {
        return $this->types;
    }

    /**
     * Union this set with another.
     */
    public function merge(self $other): self
    {
        return self::of([...$this->types, ...$other->types]);
    }
}
