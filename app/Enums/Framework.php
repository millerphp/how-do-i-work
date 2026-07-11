<?php

namespace App\Enums;

/**
 * A framework whose routing/data conventions the pipeline knows how to extract
 * (ADR-0007). Laravel ships first; adding a framework means adding a case plus
 * its extractor(s) and registration — the pipeline is untouched.
 */
enum Framework: string
{
    case Laravel = 'laravel';
    // Future: Symfony, Slim, PlainPhp — add cases + extractors, nothing else.
}
