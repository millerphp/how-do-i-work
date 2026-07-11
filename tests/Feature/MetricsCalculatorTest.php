<?php

use App\Enums\MetricKey;
use App\Enums\SymbolKind;
use App\Models\AnalysisRun;
use App\Models\AnalyzedModel;
use App\Models\CallEdge;
use App\Models\Endpoint;
use App\Models\Metric;
use App\Models\Repository;
use App\Models\SourceFile;
use App\Models\Symbol;
use App\Services\MetricsCalculator;

/**
 * Build a Run whose persisted Code Map has known, hand-counted totals for every
 * Metric, and return the Run alongside the expected `key => value` map.
 *
 * @return array{0: AnalysisRun, 1: array<string, int>}
 */
function metricsFixtureRun(): array
{
    $run = AnalysisRun::factory()->for(Repository::factory())->create();

    // 3 Source Files, 100 + 50 + 30 = 180 lines of code.
    SourceFile::factory()->for($run)->create(['line_count' => 100]);
    SourceFile::factory()->for($run)->create(['line_count' => 50]);
    SourceFile::factory()->for($run)->create(['line_count' => 30]);

    // Symbols across kinds — the lone Property must not surface as a Metric.
    Symbol::factory()->for($run)->count(2)->create(['kind' => SymbolKind::ClassKind]);
    Symbol::factory()->for($run)->create(['kind' => SymbolKind::Interface]);
    Symbol::factory()->for($run)->create(['kind' => SymbolKind::Trait]);
    Symbol::factory()->for($run)->create(['kind' => SymbolKind::Enum]);
    Symbol::factory()->for($run)->count(4)->create(['kind' => SymbolKind::Method]);
    Symbol::factory()->for($run)->count(2)->create(['kind' => SymbolKind::Function]);
    Symbol::factory()->for($run)->create(['kind' => SymbolKind::Property]);

    Endpoint::factory()->for($run)->count(2)->create();
    AnalyzedModel::factory()->for($run)->count(2)->create();

    // Call Edges across every resolution kind — 3 + 2 + 1 + 2 + 1 = 9 total.
    CallEdge::factory()->for($run)->count(3)->direct()->create();
    CallEdge::factory()->for($run)->count(2)->inferred()->create();
    CallEdge::factory()->for($run)->polymorphic()->create();
    CallEdge::factory()->for($run)->count(2)->external()->create();
    CallEdge::factory()->for($run)->unresolved()->create();

    $expected = [
        MetricKey::SourceFiles->value => 3,
        MetricKey::Loc->value => 180,
        MetricKey::Classes->value => 2,
        MetricKey::Interfaces->value => 1,
        MetricKey::Traits->value => 1,
        MetricKey::Enums->value => 1,
        MetricKey::Methods->value => 4,
        MetricKey::Functions->value => 2,
        MetricKey::Endpoints->value => 2,
        MetricKey::Models->value => 2,
        MetricKey::CallEdges->value => 9,
        MetricKey::CallsDirect->value => 3,
        MetricKey::CallsInferred->value => 2,
        MetricKey::CallsPolymorphic->value => 1,
        MetricKey::CallsExternal->value => 2,
        MetricKey::CallsUnresolved->value => 1,
    ];

    return [$run, $expected];
}

/**
 * The Run's persisted Metrics as a `key => value` map.
 *
 * @return array<string, int>
 */
function persistedMetrics(AnalysisRun $run): array
{
    return $run->metrics()->pluck('value', 'key')->all();
}

test('computes each metric to its known fixture count', function () {
    [$run, $expected] = metricsFixtureRun();

    app(MetricsCalculator::class)->calculate($run);

    expect(persistedMetrics($run))->toEqual($expected);
});

test('the resolution-kind breakdown sums to call_edges', function () {
    [$run] = metricsFixtureRun();

    app(MetricsCalculator::class)->calculate($run);

    $metrics = persistedMetrics($run);

    $breakdown = $metrics[MetricKey::CallsDirect->value]
        + $metrics[MetricKey::CallsInferred->value]
        + $metrics[MetricKey::CallsPolymorphic->value]
        + $metrics[MetricKey::CallsExternal->value]
        + $metrics[MetricKey::CallsUnresolved->value];

    expect($breakdown)->toBe($metrics[MetricKey::CallEdges->value]);
});

test('an empty run yields every metric at zero', function () {
    $run = AnalysisRun::factory()->for(Repository::factory())->create();

    app(MetricsCalculator::class)->calculate($run);

    $metrics = persistedMetrics($run);

    expect($metrics)->toHaveCount(count(MetricKey::cases()))
        ->and(array_values($metrics))->each->toBe(0);
});

test('persists exactly one row per named metric key with no stray strings', function () {
    [$run] = metricsFixtureRun();

    app(MetricsCalculator::class)->calculate($run);

    $keys = $run->metrics()->pluck('key');
    $namedKeys = collect(MetricKey::cases())->map->value;

    expect($keys->sort()->values()->all())->toBe($namedKeys->sort()->values()->all())
        ->and($keys->every(fn (string $key): bool => MetricKey::tryFrom($key) !== null))->toBeTrue();
});

test('is idempotent when re-run, replacing rather than duplicating metrics', function () {
    [$run, $expected] = metricsFixtureRun();

    $calculator = app(MetricsCalculator::class);
    $calculator->calculate($run);
    $calculator->calculate($run);

    expect(Metric::where('analysis_run_id', $run->id)->count())->toBe(count(MetricKey::cases()))
        ->and(persistedMetrics($run))->toEqual($expected);
});
