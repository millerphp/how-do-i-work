<?php

use App\Enums\AnalysisRunStatus;
use App\Enums\DiagramType;
use App\Enums\ResolutionKind;
use App\Enums\SymbolKind;
use App\Enums\Visibility;
use App\Models\AnalysisRun;
use App\Models\AnalyzedModel;
use App\Models\CallEdge;
use App\Models\Diagram;
use App\Models\Endpoint;
use App\Models\Metric;
use App\Models\OnboardingReport;
use App\Models\Repository;
use App\Models\SourceFile;
use App\Models\Symbol;
use Illuminate\Database\QueryException;

test('every factory persists a valid row', function (string $factory) {
    $model = $factory::factory()->create();

    expect($model->exists)->toBeTrue()
        ->and($model->getKey())->not->toBeNull();
})->with([
    Repository::class,
    AnalysisRun::class,
    SourceFile::class,
    Symbol::class,
    CallEdge::class,
    Endpoint::class,
    AnalyzedModel::class,
    Metric::class,
    Diagram::class,
    OnboardingReport::class,
]);

test('analysis run states set status and error', function () {
    $complete = AnalysisRun::factory()->complete()->create();
    $failed = AnalysisRun::factory()->failed()->create();

    expect($complete->status)->toBe(AnalysisRunStatus::Complete)
        ->and($complete->finished_at)->not->toBeNull()
        ->and($complete->error)->toBeNull()
        ->and($failed->status)->toBe(AnalysisRunStatus::Failed)
        ->and($failed->error)->not->toBeNull();
});

test('symbol per-kind states', function () {
    expect(Symbol::factory()->classSymbol()->create()->kind)->toBe(SymbolKind::ClassKind)
        ->and(Symbol::factory()->method()->create()->kind)->toBe(SymbolKind::Method)
        ->and(Symbol::factory()->method()->create()->visibility)->toBe(Visibility::Public)
        ->and(Symbol::factory()->functionSymbol()->create()->kind)->toBe(SymbolKind::Function);
});

test('call edge resolution states', function () {
    expect(CallEdge::factory()->direct()->create()->resolution)->toBe(ResolutionKind::Direct)
        ->and(CallEdge::factory()->inferred()->create()->resolution)->toBe(ResolutionKind::Inferred)
        ->and(CallEdge::factory()->polymorphic()->create()->resolution)->toBe(ResolutionKind::Polymorphic)
        ->and(CallEdge::factory()->external()->create()->callee_symbol_id)->toBeNull();

    $unresolved = CallEdge::factory()->unresolved()->create();

    expect($unresolved->resolution)->toBe(ResolutionKind::Unresolved)
        ->and($unresolved->callee_symbol_id)->toBeNull()
        ->and($unresolved->call_site_path)->not->toBeEmpty()
        ->and($unresolved->call_site_line)->toBeGreaterThan(0);
});

test('enum casts round-trip from the database', function () {
    $run = AnalysisRun::factory()->create(['status' => AnalysisRunStatus::Reading]);
    $symbol = Symbol::factory()->create([
        'kind' => SymbolKind::Interface,
        'visibility' => Visibility::Protected,
    ]);
    $edge = CallEdge::factory()->create(['resolution' => ResolutionKind::Inferred]);
    $diagram = Diagram::factory()->create(['type' => DiagramType::CallGraph]);

    expect($run->fresh()->status)->toBe(AnalysisRunStatus::Reading)
        ->and($symbol->fresh()->kind)->toBe(SymbolKind::Interface)
        ->and($symbol->fresh()->visibility)->toBe(Visibility::Protected)
        ->and($edge->fresh()->resolution)->toBe(ResolutionKind::Inferred)
        ->and($diagram->fresh()->type)->toBe(DiagramType::CallGraph);
});

test('json array fields round-trip', function () {
    $symbol = Symbol::factory()->classSymbol()->create();
    $model = AnalyzedModel::factory()->create();

    expect($symbol->fresh()->implements)->toBeArray()->not->toBeEmpty()
        ->and($symbol->fresh()->uses_traits)->toBeArray()
        ->and($model->fresh()->attributes)->toBeArray()->not->toBeEmpty()
        ->and($model->fresh()->relationships)->toBeArray();
});

test('repository has many analysis runs and belongs to a user', function () {
    $repository = Repository::factory()->create();
    AnalysisRun::factory()->count(3)->for($repository)->create();

    expect($repository->analysisRuns)->toHaveCount(3)
        ->and($repository->user)->not->toBeNull()
        ->and($repository->analysisRuns->first()->repository->is($repository))->toBeTrue();
});

test('an analysis run owns its whole code map', function () {
    $run = AnalysisRun::factory()->create();

    SourceFile::factory()->count(2)->for($run, 'analysisRun')->create();
    Symbol::factory()->count(2)->for($run, 'analysisRun')->create();
    CallEdge::factory()->count(2)->for($run, 'analysisRun')->create();
    Endpoint::factory()->for($run, 'analysisRun')->create();
    AnalyzedModel::factory()->for($run, 'analysisRun')->create();
    Metric::factory()->for($run, 'analysisRun')->create();
    Diagram::factory()->for($run, 'analysisRun')->create();
    OnboardingReport::factory()->for($run, 'analysisRun')->create();

    $run->refresh();

    expect($run->sourceFiles)->toHaveCount(2)
        ->and($run->symbols)->toHaveCount(2)
        ->and($run->callEdges)->toHaveCount(2)
        ->and($run->endpoints)->toHaveCount(1)
        ->and($run->analyzedModels)->toHaveCount(1)
        ->and($run->metrics)->toHaveCount(1)
        ->and($run->diagrams)->toHaveCount(1)
        ->and($run->onboardingReport)->toBeInstanceOf(OnboardingReport::class);
});

test('symbol parent and children resolve', function () {
    $parent = Symbol::factory()->classSymbol()->create();
    $method = Symbol::factory()->method()->create(['parent_symbol_id' => $parent->id]);

    expect($method->parent->is($parent))->toBeTrue()
        ->and($parent->children)->toHaveCount(1)
        ->and($parent->children->first()->is($method))->toBeTrue();
});

test('call edge caller and callee resolve', function () {
    $caller = Symbol::factory()->method()->create();
    $callee = Symbol::factory()->method()->create();
    $edge = CallEdge::factory()->create([
        'caller_symbol_id' => $caller->id,
        'callee_symbol_id' => $callee->id,
    ]);

    expect($edge->caller->is($caller))->toBeTrue()
        ->and($edge->callee->is($callee))->toBeTrue();
});

test('endpoint handler and analyzed model backing class resolve', function () {
    $handler = Symbol::factory()->method()->create();
    $endpoint = Endpoint::factory()->create(['handler_symbol_id' => $handler->id]);

    $backing = Symbol::factory()->classSymbol()->create();
    $model = AnalyzedModel::factory()->create(['symbol_id' => $backing->id]);

    expect($endpoint->handler->is($handler))->toBeTrue()
        ->and(Endpoint::factory()->closure()->create()->handler)->toBeNull()
        ->and($model->backingClass->is($backing))->toBeTrue();
});

test('deleting a repository cascades to runs and the code map', function () {
    $repository = Repository::factory()->create();
    $run = AnalysisRun::factory()->for($repository)->create();
    $file = SourceFile::factory()->for($run, 'analysisRun')->create();
    $symbol = Symbol::factory()->for($run, 'analysisRun')->create(['source_file_id' => $file->id]);
    $metric = Metric::factory()->for($run, 'analysisRun')->create();

    $repository->delete();

    expect(AnalysisRun::whereKey($run->getKey())->exists())->toBeFalse()
        ->and(SourceFile::whereKey($file->getKey())->exists())->toBeFalse()
        ->and(Symbol::whereKey($symbol->getKey())->exists())->toBeFalse()
        ->and(Metric::whereKey($metric->getKey())->exists())->toBeFalse();
});

test('repository url is unique per user', function () {
    $repository = Repository::factory()->create();

    Repository::factory()->create([
        'user_id' => $repository->user_id,
        'url' => $repository->url,
    ]);
})->throws(QueryException::class);

test('the same url may belong to different users', function () {
    $first = Repository::factory()->create();
    $second = Repository::factory()->create(['url' => $first->url]);

    expect($second->exists)->toBeTrue()
        ->and($second->user_id)->not->toBe($first->user_id);
});
