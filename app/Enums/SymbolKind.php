<?php

namespace App\Enums;

/**
 * The kind of named code construct a Symbol represents.
 *
 * The "class" case is named {@see SymbolKind::ClassKind} because `Class` is a
 * reserved constant name in PHP (it would collide with the `::class` magic
 * constant); the backing value remains the glossary term `class`.
 */
enum SymbolKind: string
{
    case ClassKind = 'class';
    case Interface = 'interface';
    case Trait = 'trait';
    case Enum = 'enum';
    case Method = 'method';
    case Function = 'function';
    case Property = 'property';
}
