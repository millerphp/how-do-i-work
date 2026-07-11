<?php

namespace App\Enums;

/**
 * How a Call Edge was resolved to its callee (ADR-0004).
 */
enum ResolutionKind: string
{
    case Direct = 'direct';
    case Inferred = 'inferred';
    case Polymorphic = 'polymorphic';
    case Unresolved = 'unresolved';
    case External = 'external';
}
