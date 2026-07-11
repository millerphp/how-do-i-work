<?php

namespace App\Support;

/**
 * Small helpers for emitting Mermaid source that always parses (diagram-format.md).
 *
 * Symbol names routinely contain characters special to Mermaid (`\`, `[]`, `{}`,
 * `<>`, `|`, `"`). Wrapping every human-readable label in double quotes neutralises
 * all of them except the quote itself, which is replaced with the Mermaid entity
 * code `#quot;` — so a raw quote can never terminate a label early (ADR-0003).
 */
final class Mermaid
{
    /**
     * Quote and escape arbitrary text for use as a Mermaid node/edge label.
     *
     * Newlines are flattened to spaces and embedded double quotes become the
     * `#quot;` entity code. The returned string includes its surrounding quotes.
     */
    public static function label(string $text): string
    {
        $flattened = str_replace(["\r\n", "\r", "\n"], ' ', $text);
        $escaped = str_replace('"', '#quot;', $flattened);

        return '"'.$escaped.'"';
    }
}
