<?php

namespace App\Enums;

/**
 * The fixed, named set of summary Metric keys computed over a Run's Code Map
 * (metrics-summary.md). This enum is the single source of truth for Metric
 * keys — no Metric key should ever be a bare string elsewhere in the code.
 *
 * Adding a Metric means adding a case here (and updating the spec), never
 * scattering a new magic string.
 */
enum MetricKey: string
{
    case SourceFiles = 'source_files';
    case Loc = 'loc';
    case Classes = 'classes';
    case Interfaces = 'interfaces';
    case Traits = 'traits';
    case Enums = 'enums';
    case Methods = 'methods';
    case Functions = 'functions';
    case Endpoints = 'endpoints';
    case Models = 'models';
    case CallEdges = 'call_edges';
    case CallsDirect = 'calls_direct';
    case CallsInferred = 'calls_inferred';
    case CallsPolymorphic = 'calls_polymorphic';
    case CallsExternal = 'calls_external';
    case CallsUnresolved = 'calls_unresolved';

    /**
     * The Metric key that counts Symbols of the given kind, or `null` for kinds
     * that are not surfaced as a headline Metric (e.g. properties).
     */
    public static function forSymbolKind(SymbolKind $kind): ?self
    {
        return match ($kind) {
            SymbolKind::ClassKind => self::Classes,
            SymbolKind::Interface => self::Interfaces,
            SymbolKind::Trait => self::Traits,
            SymbolKind::Enum => self::Enums,
            SymbolKind::Method => self::Methods,
            SymbolKind::Function => self::Functions,
            SymbolKind::Property => null,
        };
    }

    /**
     * The Metric key for the Call Edge resolution-kind breakdown. Every
     * {@see ResolutionKind} maps to a key, so the breakdown always sums to
     * `call_edges` (ADR-0004 honesty counter).
     */
    public static function forResolutionKind(ResolutionKind $resolution): self
    {
        return match ($resolution) {
            ResolutionKind::Direct => self::CallsDirect,
            ResolutionKind::Inferred => self::CallsInferred,
            ResolutionKind::Polymorphic => self::CallsPolymorphic,
            ResolutionKind::External => self::CallsExternal,
            ResolutionKind::Unresolved => self::CallsUnresolved,
        };
    }
}
