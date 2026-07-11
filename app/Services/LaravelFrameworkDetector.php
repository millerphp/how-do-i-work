<?php

namespace App\Services;

use App\Contracts\FrameworkDetector;
use App\Enums\Framework;
use App\Support\FrameworkSet;
use App\Support\SymbolTable;

/**
 * Detects Laravel from static signals only (ADR-0001): a `laravel/framework`
 * requirement in `composer.json`, an `artisan` marker file at the source root, or
 * an in-source class that extends an `Illuminate\` base. None of these execute the
 * target — `composer.json` is decoded as data, files are only stat'd/read.
 */
class LaravelFrameworkDetector implements FrameworkDetector
{
    public function detect(string $sourcePath, SymbolTable $symbols): FrameworkSet
    {
        if ($this->usesLaravel($sourcePath, $symbols)) {
            return FrameworkSet::of(Framework::Laravel);
        }

        return FrameworkSet::none();
    }

    /**
     * Whether any Laravel signal is present.
     */
    private function usesLaravel(string $sourcePath, SymbolTable $symbols): bool
    {
        $root = rtrim($sourcePath, '/');

        return $this->composerRequiresLaravel($root.'/composer.json')
            || is_file($root.'/artisan')
            || $this->hasIlluminateBaseClass($symbols);
    }

    /**
     * Whether `composer.json` requires `laravel/framework` (reading data, not code).
     */
    private function composerRequiresLaravel(string $composerPath): bool
    {
        if (! is_file($composerPath)) {
            return false;
        }

        $decoded = json_decode((string) file_get_contents($composerPath), true);

        if (! is_array($decoded)) {
            return false;
        }

        foreach (['require', 'require-dev'] as $section) {
            $requires = $decoded[$section] ?? null;

            if (is_array($requires) && array_key_exists('laravel/framework', $requires)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether any in-source type extends an `Illuminate\` base class (convention).
     */
    private function hasIlluminateBaseClass(SymbolTable $symbols): bool
    {
        return $symbols->types()->contains(
            fn ($type): bool => $type->extends !== null
                && str_starts_with(ltrim($type->extends, '\\'), 'Illuminate\\'),
        );
    }
}
