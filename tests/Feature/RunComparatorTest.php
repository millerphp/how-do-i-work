<?php

use App\Enums\SymbolKind;
use App\Enums\Visibility;
use App\Models\AnalysisRun;
use App\Models\AnalyzedModel;
use App\Models\Endpoint;
use App\Models\Metric;
use App\Models\Repository;
use App\Models\Symbol;
use App\Services\RunComparator;
use App\Support\RunComparison;

/**
 * Create a Symbol on a Run with a given FQN, overriding any attributes.
 *
 * @param  array<string, mixed>  $overrides
 */
function makeSymbol(AnalysisRun $run, string $fqn, array $overrides = []): Symbol
{
    return Symbol::factory()->for($run, 'analysisRun')->create(array_merge([
        'fully_qualified_name' => $fqn,
        'name' => class_basename($fqn),
    ], $overrides));
}

/**
 * Two complete Runs of the same fresh Repository, as [base, head].
 *
 * @return array{0: AnalysisRun, 1: AnalysisRun}
 */
function twoRunsOfOneRepository(): array
{
    $repository = Repository::factory()->create();

    return [
        AnalysisRun::factory()->complete()->for($repository)->create(),
        AnalysisRun::factory()->complete()->for($repository)->create(),
    ];
}

it('diffs symbols into added, removed, and changed matched by FQN', function () {
    [$base, $head] = twoRunsOfOneRepository();

    makeSymbol($base, 'App\\Stays', ['visibility' => Visibility::Public]);   // changed
    makeSymbol($base, 'App\\Gone');                                          // removed

    makeSymbol($head, 'App\\Stays', ['visibility' => Visibility::Private]);  // changed
    makeSymbol($head, 'App\\Fresh');                                         // added

    $comparison = (new RunComparator)->compare($base, $head);
    $symbols = $comparison->symbolChanges;

    expect($symbols->added)->toHaveCount(1)
        ->and($symbols->added[0]->fully_qualified_name)->toBe('App\\Fresh')
        ->and($symbols->removed)->toHaveCount(1)
        ->and($symbols->removed[0]->fully_qualified_name)->toBe('App\\Gone')
        ->and($symbols->changed)->toHaveCount(1)
        ->and($symbols->changed[0]->key)->toBe('App\\Stays')
        ->and($symbols->changed[0]->base->visibility)->toBe(Visibility::Public)
        ->and($symbols->changed[0]->head->visibility)->toBe(Visibility::Private);
});

it('treats a symbol whose extends/implements/traits change as changed', function () {
    [$base, $head] = twoRunsOfOneRepository();

    makeSymbol($base, 'App\\Post', [
        'kind' => SymbolKind::ClassKind,
        'extends' => 'App\\Models\\Model',
        'implements' => ['App\\Contracts\\Arrayable'],
        'uses_traits' => ['App\\Concerns\\HasUuids'],
    ]);
    makeSymbol($head, 'App\\Post', [
        'kind' => SymbolKind::ClassKind,
        'extends' => 'Illuminate\\Database\\Eloquent\\Model',
        'implements' => ['App\\Contracts\\Arrayable'],
        'uses_traits' => ['App\\Concerns\\HasUuids'],
    ]);

    $symbols = (new RunComparator)->compare($base, $head)->symbolChanges;

    expect($symbols->changed)->toHaveCount(1)
        ->and($symbols->added)->toBeEmpty()
        ->and($symbols->removed)->toBeEmpty();
});

it('diffs endpoints matched by method + uri, detecting middleware changes', function () {
    [$base, $head] = twoRunsOfOneRepository();

    Endpoint::factory()->for($base, 'analysisRun')->closure()->create([
        'http_method' => 'GET', 'uri' => '/dashboard', 'middleware' => ['web', 'auth'],
    ]); // changed (middleware)
    Endpoint::factory()->for($base, 'analysisRun')->closure()->create([
        'http_method' => 'DELETE', 'uri' => '/legacy', 'middleware' => ['web'],
    ]); // removed

    Endpoint::factory()->for($head, 'analysisRun')->closure()->create([
        'http_method' => 'GET', 'uri' => '/dashboard', 'middleware' => ['web', 'auth', 'verified'],
    ]); // changed (middleware)
    Endpoint::factory()->for($head, 'analysisRun')->closure()->create([
        'http_method' => 'POST', 'uri' => '/reports', 'middleware' => ['web'],
    ]); // added

    $endpoints = (new RunComparator)->compare($base, $head)->endpointChanges;

    expect($endpoints->added)->toHaveCount(1)
        ->and($endpoints->added[0]->uri)->toBe('/reports')
        ->and($endpoints->removed)->toHaveCount(1)
        ->and($endpoints->removed[0]->uri)->toBe('/legacy')
        ->and($endpoints->changed)->toHaveCount(1)
        ->and($endpoints->changed[0]->key)->toBe('GET /dashboard')
        ->and($endpoints->changed[0]->head->middleware)->toContain('verified');
});

it('detects an endpoint whose handler symbol changed', function () {
    [$base, $head] = twoRunsOfOneRepository();

    $baseHandler = makeSymbol($base, 'App\\Http\\OldController@index', ['kind' => SymbolKind::Method]);
    $headHandler = makeSymbol($head, 'App\\Http\\NewController@index', ['kind' => SymbolKind::Method]);

    Endpoint::factory()->for($base, 'analysisRun')->create([
        'http_method' => 'GET', 'uri' => '/home', 'handler_symbol_id' => $baseHandler->id, 'middleware' => ['web'],
    ]);
    Endpoint::factory()->for($head, 'analysisRun')->create([
        'http_method' => 'GET', 'uri' => '/home', 'handler_symbol_id' => $headHandler->id, 'middleware' => ['web'],
    ]);

    $endpoints = (new RunComparator)->compare($base, $head)->endpointChanges;

    expect($endpoints->changed)->toHaveCount(1)
        ->and($endpoints->changed[0]->base->handler->fully_qualified_name)->toBe('App\\Http\\OldController@index')
        ->and($endpoints->changed[0]->head->handler->fully_qualified_name)->toBe('App\\Http\\NewController@index');
});

it('diffs models matched by backing class FQN, detecting attribute changes', function () {
    [$base, $head] = twoRunsOfOneRepository();

    $baseUser = makeSymbol($base, 'App\\Models\\User');
    $headUser = makeSymbol($head, 'App\\Models\\User');
    $baseGone = makeSymbol($base, 'App\\Models\\Legacy');
    $headNew = makeSymbol($head, 'App\\Models\\Report');

    AnalyzedModel::factory()->for($base, 'analysisRun')->create([
        'symbol_id' => $baseUser->id, 'attributes' => ['id', 'name'], 'relationships' => [],
    ]); // changed (attributes)
    AnalyzedModel::factory()->for($base, 'analysisRun')->create([
        'symbol_id' => $baseGone->id, 'attributes' => ['id'], 'relationships' => [],
    ]); // removed

    AnalyzedModel::factory()->for($head, 'analysisRun')->create([
        'symbol_id' => $headUser->id, 'attributes' => ['id', 'name', 'email'], 'relationships' => [],
    ]); // changed (attributes)
    AnalyzedModel::factory()->for($head, 'analysisRun')->create([
        'symbol_id' => $headNew->id, 'attributes' => ['id'], 'relationships' => [],
    ]); // added

    $models = (new RunComparator)->compare($base, $head)->modelChanges;

    expect($models->added)->toHaveCount(1)
        ->and($models->added[0]->backingClass->fully_qualified_name)->toBe('App\\Models\\Report')
        ->and($models->removed)->toHaveCount(1)
        ->and($models->removed[0]->backingClass->fully_qualified_name)->toBe('App\\Models\\Legacy')
        ->and($models->changed)->toHaveCount(1)
        ->and($models->changed[0]->key)->toBe('App\\Models\\User')
        ->and($models->changed[0]->head->attributes)->toContain('email');
});

it('computes signed metric deltas across keys present in either run', function () {
    [$base, $head] = twoRunsOfOneRepository();

    Metric::factory()->for($base, 'analysisRun')->create(['key' => 'classes', 'value' => 40]);
    Metric::factory()->for($base, 'analysisRun')->create(['key' => 'methods', 'value' => 300]);
    Metric::factory()->for($base, 'analysisRun')->create(['key' => 'loc', 'value' => 18000]);

    Metric::factory()->for($head, 'analysisRun')->create(['key' => 'classes', 'value' => 43]);
    Metric::factory()->for($head, 'analysisRun')->create(['key' => 'methods', 'value' => 288]);
    Metric::factory()->for($head, 'analysisRun')->create(['key' => 'endpoints', 'value' => 5]);

    $deltas = (new RunComparator)->compare($base, $head)->metricDeltas;

    expect($deltas)->toBe([
        'classes' => 3,
        'endpoints' => 5,   // only in head → head - 0
        'loc' => -18000,    // only in base → 0 - base
        'methods' => -12,
    ]);
});

it('yields an empty diff for identical code maps', function () {
    [$base, $head] = twoRunsOfOneRepository();

    foreach ([$base, $head] as $run) {
        makeSymbol($run, 'App\\Models\\User', ['visibility' => Visibility::Public]);
        Endpoint::factory()->for($run, 'analysisRun')->closure()->create([
            'http_method' => 'GET', 'uri' => '/home', 'middleware' => ['web'],
        ]);
        Metric::factory()->for($run, 'analysisRun')->create(['key' => 'classes', 'value' => 1]);
    }

    $comparison = (new RunComparator)->compare($base, $head);

    expect($comparison->isEmpty())->toBeTrue()
        ->and($comparison->symbolChanges->isEmpty())->toBeTrue()
        ->and($comparison->endpointChanges->isEmpty())->toBeTrue()
        ->and($comparison->modelChanges->isEmpty())->toBeTrue()
        ->and($comparison->metricDeltas)->toBe(['classes' => 0]);
});

it('exposes the base and head run ids on the comparison', function () {
    [$base, $head] = twoRunsOfOneRepository();

    $comparison = (new RunComparator)->compare($base, $head);

    expect($comparison)->toBeInstanceOf(RunComparison::class)
        ->and($comparison->baseRunId)->toBe($base->id)
        ->and($comparison->headRunId)->toBe($head->id);
});

it('throws when comparing runs from different repositories', function () {
    $base = AnalysisRun::factory()->complete()->create();
    $head = AnalysisRun::factory()->complete()->create();

    expect($base->repository_id)->not->toBe($head->repository_id);

    (new RunComparator)->compare($base, $head);
})->throws(InvalidArgumentException::class, 'different Repositories');
