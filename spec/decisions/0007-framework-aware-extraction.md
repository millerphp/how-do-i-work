# ADR 0007 — Framework-aware extraction: Laravel-first, pluggable by framework

**Status:** Accepted

## Context

Endpoints and Models are framework-specific: routes and data models look different in
Laravel, Symfony, Slim, or plain PHP. We want to ship value quickly on the codebases
we care about first, without painting ourselves into a corner when we later support
more frameworks. (Symbols and the Call Graph are framework-agnostic and are unaffected
by this decision.)

## Decision

- **Start with Laravel.** Endpoint extraction understands Laravel routing conventions;
  Model extraction understands Eloquent conventions. This is the initial supported
  framework.
- **Design for expansion.** Framework-specific extraction sits behind a **per-framework
  extractor seam** (e.g. an `EndpointExtractor` / `ModelExtractor` contract with a
  Laravel implementation now, and room for `Symfony…`, `Slim…`, `PlainPhp…` later).
  Adding a framework means adding implementations, not rewriting the pipeline.
- **Be explicit about coverage.** When a Repository uses a framework we don't yet
  extract, the Run reports "no endpoints/models detected for a supported framework"
  rather than silently implying the repo has none.

## Consequences

- **Enables:** fast, high-quality Laravel support now; a clean path to more frameworks
  without disturbing ingestion, resolution, diagrams, or the report.
- **Constrains:** results for non-Laravel repos are limited to the framework-agnostic
  map (Symbols, Call Graph, Metrics) until an extractor exists; the extractor seam and
  a way to detect/route by framework must be defined when the interfaces are pinned.

## Supersedes / Superseded by

Resolves OQ-5.
