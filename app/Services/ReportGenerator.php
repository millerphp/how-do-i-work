<?php

namespace App\Services;

use App\Enums\DiagramType;
use App\Enums\MetricKey;
use App\Enums\ResolutionKind;
use App\Models\AnalysisRun;
use App\Models\AnalyzedModel;
use App\Models\CallEdge;
use App\Models\Diagram;
use App\Models\Endpoint;
use App\Models\OnboardingReport;
use App\Support\ParseGap;
use App\Support\StaticAnalysisResult;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/**
 * Compiles the downloadable Markdown Onboarding Report (onboarding-report.md,
 * report-format.md) from a complete Run's persisted Code Map, plus the parse
 * gaps and framework notes carried in-memory on the {@see StaticAnalysisResult}
 * (they are never persisted — the report is the one place they surface).
 *
 * The section order and headings are a fixed contract (report-format.md) so two
 * Runs' reports stay diff-able. Output is deterministic for a given Code Map:
 * every list is sorted by a stable key (Symbols/Endpoints/Models by FQN or
 * method+URI, unresolved calls by call site). Diagrams embed verbatim from the
 * persisted {@see Diagram::$source} — the single source of truth (ADR-0003), so
 * the report never re-renders and always matches the Diagram Viewer.
 *
 * The report is persisted as the Run's one {@see OnboardingReport}
 * (idempotent via the run's `hasOne`), so re-running a Run replaces its report.
 */
class ReportGenerator
{
    /**
     * Compile and persist the Onboarding Report for the Run.
     *
     * The `generated_at` timestamp is captured once and used both in the
     * Markdown body and the persisted column so the two never disagree.
     */
    public function generate(AnalysisRun $run, StaticAnalysisResult $analysis): void
    {
        $generatedAt = now();

        $markdown = $this->compile($run, $analysis, $generatedAt);

        $run->onboardingReport()->updateOrCreate([], [
            'markdown' => $markdown,
            'generated_at' => $generatedAt,
        ]);
    }

    /**
     * Assemble the full Markdown document in the fixed section order.
     */
    private function compile(AnalysisRun $run, StaticAnalysisResult $analysis, CarbonInterface $generatedAt): string
    {
        /** @var array<string, int> $metrics */
        $metrics = $run->metrics()->pluck('value', 'key')->all();

        /** @var array<string, Diagram> $diagrams */
        $diagrams = $run->diagrams()->get()->keyBy(fn (Diagram $diagram): string => $diagram->type->value)->all();

        $sections = [
            $this->header($run, $generatedAt),
            $this->atAGlance($metrics),
            $this->architecture($metrics, $diagrams[DiagramType::ClassDiagram->value] ?? null),
            $this->endpoints($run, $diagrams[DiagramType::RouteMap->value] ?? null),
            $this->models($run, $diagrams[DiagramType::Model->value] ?? null),
            $this->callGraph($metrics, $diagrams[DiagramType::CallGraph->value] ?? null),
            $this->knownGaps($run, $analysis),
        ];

        return implode("\n\n", $sections)."\n";
    }

    /**
     * Title and the metadata block (repo, ref, commit, generated timestamp).
     */
    private function header(AnalysisRun $run, CarbonInterface $generatedAt): string
    {
        $name = $this->repositoryName($run->repository->url);

        return implode("\n", [
            "# Onboarding Report — {$name}",
            '',
            '- Repository: '.$run->repository->url,
            '- Ref: '.$run->ref.'  ·  Commit: '.($run->commit_sha ?? 'unknown'),
            '- Generated: '.$generatedAt->toIso8601String(),
        ]);
    }

    /**
     * "At a glance": the full headline Metric set as a table, in enum order.
     *
     * @param  array<string, int>  $metrics
     */
    private function atAGlance(array $metrics): string
    {
        $rows = [];

        foreach (MetricKey::cases() as $key) {
            $rows[] = '| '.$this->metricLabel($key).' | '.($metrics[$key->value] ?? 0).' |';
        }

        return implode("\n", [
            '## At a glance',
            '',
            '| Metric | Value |',
            '| --- | ---: |',
            ...$rows,
        ]);
    }

    /**
     * "Architecture": the class Diagram plus a short derived narrative.
     *
     * @param  array<string, int>  $metrics
     */
    private function architecture(array $metrics, ?Diagram $classDiagram): string
    {
        $narrative = sprintf(
            'The codebase defines %d %s, %d %s, %d %s and %d %s across %d %s (%d lines of code).',
            $metrics[MetricKey::Classes->value] ?? 0,
            Str::plural('class', $metrics[MetricKey::Classes->value] ?? 0),
            $metrics[MetricKey::Interfaces->value] ?? 0,
            Str::plural('interface', $metrics[MetricKey::Interfaces->value] ?? 0),
            $metrics[MetricKey::Traits->value] ?? 0,
            Str::plural('trait', $metrics[MetricKey::Traits->value] ?? 0),
            $metrics[MetricKey::Enums->value] ?? 0,
            Str::plural('enum', $metrics[MetricKey::Enums->value] ?? 0),
            $metrics[MetricKey::SourceFiles->value] ?? 0,
            Str::plural('source file', $metrics[MetricKey::SourceFiles->value] ?? 0),
            $metrics[MetricKey::Loc->value] ?? 0,
        );

        return implode("\n\n", [
            '## Architecture',
            $this->mermaid($classDiagram),
            $narrative,
        ]);
    }

    /**
     * "Endpoints": a method/uri/handler/middleware table + the route-map Diagram.
     */
    private function endpoints(AnalysisRun $run, ?Diagram $routeMap): string
    {
        $endpoints = $run->endpoints()
            ->with('handler')
            ->get()
            ->sortBy([
                fn (Endpoint $endpoint): string => $endpoint->uri,
                fn (Endpoint $endpoint): string => $endpoint->http_method,
            ])
            ->values();

        $body = ['## Endpoints', ''];

        if ($endpoints->isEmpty()) {
            $body[] = 'No HTTP endpoints were found.';
        } else {
            $body[] = '| Method | URI | Handler | Middleware |';
            $body[] = '| --- | --- | --- | --- |';

            foreach ($endpoints as $endpoint) {
                $handler = $endpoint->handler === null
                    ? '_(closure)_'
                    : $endpoint->handler->fully_qualified_name;
                $middleware = $endpoint->middleware === null || $endpoint->middleware === []
                    ? '—'
                    : implode(', ', $endpoint->middleware);

                $body[] = '| '.implode(' | ', [
                    $this->cell($endpoint->http_method),
                    $this->cell($endpoint->uri),
                    $this->cell($handler),
                    $this->cell($middleware),
                ]).' |';
            }
        }

        return implode("\n", $body)."\n\n".$this->mermaid($routeMap);
    }

    /**
     * "Models": each Model's attributes and relationships + the ER Diagram.
     */
    private function models(AnalysisRun $run, ?Diagram $modelDiagram): string
    {
        $models = $run->analyzedModels()
            ->with('backingClass')
            ->get()
            ->sortBy(fn (AnalyzedModel $model): string => $model->backingClass->fully_qualified_name)
            ->values();

        $body = ['## Models', ''];

        if ($models->isEmpty()) {
            $body[] = 'No data models were found.';
        } else {
            foreach ($models as $model) {
                $body = array_merge($body, $this->modelEntry($model));
            }
        }

        return implode("\n", $body)."\n\n".$this->mermaid($modelDiagram);
    }

    /**
     * The Markdown lines describing a single Model.
     *
     * @return list<string>
     */
    private function modelEntry(AnalyzedModel $model): array
    {
        $name = $model->backingClass->fully_qualified_name;

        /** @var list<string> $attributes */
        $attributes = $model->getAttribute('attributes') ?? [];
        sort($attributes);

        /** @var list<array{name?: string, type?: string, related?: string}> $relationships */
        $relationships = $model->relationships ?? [];

        $lines = ["### {$name}", ''];

        $lines[] = 'Attributes: '.($attributes === [] ? '_none_' : implode(', ', $attributes));
        $lines[] = '';

        if ($relationships === []) {
            $lines[] = 'Relationships: _none_';
        } else {
            $sorted = collect($relationships)
                ->sortBy(fn (array $relationship): string => $relationship['name'] ?? '')
                ->values();

            $lines[] = '| Relationship | Type | Related |';
            $lines[] = '| --- | --- | --- |';

            foreach ($sorted as $relationship) {
                $lines[] = '| '.implode(' | ', [
                    $this->cell($relationship['name'] ?? '—'),
                    $this->cell($relationship['type'] ?? '—'),
                    $this->cell($relationship['related'] ?? '—'),
                ]).' |';
            }
        }

        $lines[] = '';

        return $lines;
    }

    /**
     * "Call Graph": the scoped call-graph Diagram + resolution-kind counts, with
     * an explicit note when the Diagram was capped (no silent truncation).
     *
     * @param  array<string, int>  $metrics
     */
    private function callGraph(array $metrics, ?Diagram $callGraph): string
    {
        $rows = [];

        foreach (ResolutionKind::cases() as $kind) {
            $key = MetricKey::forResolutionKind($kind);
            $rows[] = '| '.ucfirst($kind->value).' | '.($metrics[$key->value] ?? 0).' |';
        }

        $body = [
            '## Call Graph',
            '',
            $this->mermaid($callGraph),
            '',
            '| Resolution | Count |',
            '| --- | ---: |',
            ...$rows,
            '',
            '| Total call edges | '.($metrics[MetricKey::CallEdges->value] ?? 0).' |',
        ];

        if ($callGraph !== null && $callGraph->truncated) {
            $body[] = '';
            $body[] = '> '.($callGraph->omitted_note ?? 'The call-graph diagram was truncated; some edges are omitted.');
        }

        return implode("\n", $body);
    }

    /**
     * "Known Gaps" (mandatory, never empty-by-omission): parse gaps, framework
     * notes, the enumerated `unresolved` calls (file:line), and the standing
     * static-analysis-limits statement (ADR-0001).
     */
    private function knownGaps(AnalysisRun $run, StaticAnalysisResult $analysis): string
    {
        $body = ['## Known Gaps', ''];

        // Parse gaps.
        $gaps = collect($analysis->gaps)
            ->sortBy([
                fn (ParseGap $gap): string => $gap->path,
                fn (ParseGap $gap): int => $gap->line,
            ])
            ->values();

        $body[] = '### Parse gaps';
        $body[] = '';

        if ($gaps->isEmpty()) {
            $body[] = 'None — every source file parsed cleanly.';
        } else {
            foreach ($gaps as $gap) {
                $location = $gap->line >= 0 ? $gap->path.':'.$gap->line : $gap->path;
                $body[] = '- '.$location.' — '.$gap->message;
            }
        }

        $body[] = '';

        // Framework / analysis notes.
        $body[] = '### Notes';
        $body[] = '';

        if ($analysis->notes === []) {
            $body[] = 'None.';
        } else {
            foreach ($analysis->notes as $note) {
                $body[] = '- '.$note;
            }
        }

        $body[] = '';

        // Enumerated unresolved calls (ADR-0004 residue).
        $unresolved = $run->callEdges()
            ->where('resolution', ResolutionKind::Unresolved)
            ->with('caller')
            ->get()
            ->sortBy([
                fn (CallEdge $edge): string => $edge->call_site_path,
                fn (CallEdge $edge): int => $edge->call_site_line,
            ])
            ->values();

        $body[] = '### Unresolved calls';
        $body[] = '';

        if ($unresolved->isEmpty()) {
            $body[] = 'None — every resolvable call site was resolved.';
        } else {
            foreach ($unresolved as $edge) {
                $caller = $edge->caller->fully_qualified_name;
                $body[] = '- '.$edge->call_site_path.':'.$edge->call_site_line.' (in '.$caller.')';
            }
        }

        $body[] = '';
        $body[] = '### Static-analysis limits';
        $body[] = '';
        $body[] = 'This report is produced by reading source into an abstract syntax tree, never by '
            .'executing the code (ADR-0001). Behaviour only knowable at runtime — dynamic dispatch on a '
            .'computed method or class name, `call_user_func` on runtime callables, reflection-based '
            .'dispatch, and routes or bindings registered from runtime data — is enumerated above rather '
            .'than guessed, so the map is honest about its own edges.';

        return implode("\n", $body);
    }

    /**
     * Embed a Diagram's persisted Mermaid source as a fenced ```mermaid block.
     * Falls back to an empty fence when the Diagram is somehow absent.
     */
    private function mermaid(?Diagram $diagram): string
    {
        $source = $diagram !== null ? $diagram->source : '';

        return "```mermaid\n".$source."\n```";
    }

    /**
     * Escape a value for safe inclusion in a Markdown table cell (pipes and
     * newlines would otherwise break the row).
     */
    private function cell(string $value): string
    {
        return str_replace(['|', "\n"], ['\\|', ' '], $value);
    }

    /**
     * A human-readable label for a Metric key (e.g. `calls_direct` → "Calls Direct").
     */
    private function metricLabel(MetricKey $key): string
    {
        return Str::of($key->value)->replace('_', ' ')->title()->toString();
    }

    /**
     * Derive a display name ("owner/repo") from a GitHub URL for the title.
     */
    private function repositoryName(string $url): string
    {
        $path = trim((string) parse_url($url, PHP_URL_PATH), '/');

        return $path !== '' ? $path : $url;
    }
}
