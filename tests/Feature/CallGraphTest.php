<?php

use App\Enums\AnalysisRunStatus;
use App\Enums\ResolutionKind;
use App\Jobs\ProcessAnalysisRun;
use App\Models\AnalysisRun;
use App\Models\CallEdge;
use App\Models\Repository;
use App\Models\User;
use App\Services\CallGraphBuilder;
use App\Services\StaticAnalyzer;
use Illuminate\Database\Eloquent\Collection;
use Tests\Support\FakeSourceFetcher;

/**
 * Analyze the call-graph fixture tree and build its Call Graph against a Run.
 */
function analyzeCallGraph(): AnalysisRun
{
    $run = AnalysisRun::factory()->for(Repository::factory())->create([
        'status' => AnalysisRunStatus::Reading,
    ]);

    $analysis = app(StaticAnalyzer::class)->analyze($run, callGraphTreePath());
    app(CallGraphBuilder::class)->build($run, $analysis->symbolTable, $analysis->typeIndex);

    return $run;
}

/**
 * The Call Edges originating from a caller Symbol, with their callee loaded.
 *
 * @return Collection<int, CallEdge>
 */
function callEdgesFrom(AnalysisRun $run, string $callerFqn): Collection
{
    $caller = $run->symbols()->where('fully_qualified_name', $callerFqn)->sole();

    return CallEdge::where('caller_symbol_id', $caller->id)->with('callee')->get();
}

test('a static call persists a direct edge mapping caller and callee to symbol ids', function () {
    $run = analyzeCallGraph();

    $callee = $run->symbols()->where('fully_qualified_name', 'App\Graph\B::help')->sole();
    $edge = callEdgesFrom($run, 'App\Graph\A::run')->sole();

    expect($edge->resolution)->toBe(ResolutionKind::Direct)
        ->and($edge->callee_symbol_id)->toBe($callee->id)
        ->and($edge->call_site_path)->toBe('src/Statics.php')
        ->and($edge->call_site_line)->toBeGreaterThan(0);
});

test('a constructor-injected typed property yields one inferred edge to the concrete method', function () {
    $edges = callEdgesFrom(analyzeCallGraph(), 'App\Graph\Consumer::handle');

    expect($edges)->toHaveCount(1)
        ->and($edges->first()->resolution)->toBe(ResolutionKind::Inferred)
        ->and($edges->first()->callee->fully_qualified_name)->toBe('App\Graph\Service::do');
});

test('an interface receiver fans out to one polymorphic edge per in-source implementer', function () {
    $edges = callEdgesFrom(analyzeCallGraph(), 'App\Graph\Dispatcher::fire');

    expect($edges)->toHaveCount(2)
        ->and($edges->pluck('resolution')->unique()->all())->toBe([ResolutionKind::Polymorphic])
        ->and($edges->pluck('callee.fully_qualified_name')->all())
        ->toContain('App\Graph\SmsNotifier::notify')
        ->toContain('App\Graph\EmailNotifier::notify');
});

test('a variable method name records one unresolved edge with no callee but a call site', function () {
    $edges = callEdgesFrom(analyzeCallGraph(), 'App\Graph\Dynamic::call');

    expect($edges)->toHaveCount(1)
        ->and($edges->first()->resolution)->toBe(ResolutionKind::Unresolved)
        ->and($edges->first()->callee_symbol_id)->toBeNull()
        ->and($edges->first()->call_site_path)->toBe('src/Dynamic.php')
        ->and($edges->first()->call_site_line)->toBeGreaterThan(0);
});

test('a call into a vendor class not in source is external with a null callee', function () {
    $edges = callEdgesFrom(analyzeCallGraph(), 'App\Graph\Caller::ping');

    expect($edges)->toHaveCount(1)
        ->and($edges->first()->resolution)->toBe(ResolutionKind::External)
        ->and($edges->first()->callee_symbol_id)->toBeNull();
});

test('a self-recursive method persists a self-edge', function () {
    $edge = callEdgesFrom(analyzeCallGraph(), 'App\Graph\Recursive::loop')->sole();

    expect($edge->resolution)->toBe(ResolutionKind::Direct)
        ->and($edge->callee_symbol_id)->toBe($edge->caller_symbol_id);
});

test('the job resolves and persists the call graph and completes the run', function () {
    $user = User::factory()->create();
    $repository = Repository::factory()->forUser($user)->create();
    $run = AnalysisRun::factory()->for($repository)->create([
        'status' => AnalysisRunStatus::Queued,
        'commit_sha' => null,
    ]);

    $fetcher = new FakeSourceFetcher(path: callGraphTreePath());

    (new ProcessAnalysisRun($run, $user->id))->handle($fetcher, app(StaticAnalyzer::class), app(CallGraphBuilder::class));

    $run->refresh();

    expect($run->status)->toBe(AnalysisRunStatus::Complete)
        ->and($run->callEdges()->count())->toBeGreaterThan(0)
        ->and($run->callEdges()->where('resolution', ResolutionKind::Polymorphic)->count())->toBe(2)
        ->and($run->callEdges()->where('resolution', ResolutionKind::Unresolved)->count())->toBeGreaterThanOrEqual(1);
});
