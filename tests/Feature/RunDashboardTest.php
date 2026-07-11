<?php

use App\Enums\AnalysisRunStatus;
use App\Enums\DiagramType;
use App\Enums\SymbolKind;
use App\Enums\Visibility;
use App\Http\Middleware\HandleInertiaRequests;
use App\Jobs\ProcessAnalysisRun;
use App\Models\AnalysisRun;
use App\Models\AnalyzedModel;
use App\Models\Diagram;
use App\Models\Endpoint;
use App\Models\OnboardingReport;
use App\Models\Repository;
use App\Models\Symbol;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Build a complete Run with a small but real Code Map (symbols, an endpoint,
 * a model, metrics, all four diagrams, and a report).
 */
function completeRunWithCodeMap(Repository $repository): AnalysisRun
{
    $run = AnalysisRun::factory()->for($repository)->complete()->create([
        'commit_sha' => str_repeat('a', 40),
    ]);

    $controller = Symbol::factory()->for($run)->create([
        'kind' => SymbolKind::ClassKind,
        'name' => 'UserController',
        'fully_qualified_name' => 'App\\Http\\Controllers\\UserController',
    ]);

    $handler = Symbol::factory()->for($run)->create([
        'kind' => SymbolKind::Method,
        'name' => 'index',
        'fully_qualified_name' => 'App\\Http\\Controllers\\UserController@index',
        'visibility' => Visibility::Public,
        'parent_symbol_id' => $controller->id,
    ]);

    $modelSymbol = Symbol::factory()->for($run)->create([
        'kind' => SymbolKind::ClassKind,
        'name' => 'User',
        'fully_qualified_name' => 'App\\Models\\User',
    ]);

    Endpoint::factory()->for($run)->create([
        'http_method' => 'GET',
        'uri' => '/users',
        'handler_symbol_id' => $handler->id,
        'middleware' => ['web', 'auth'],
    ]);

    AnalyzedModel::factory()->for($run)->create([
        'symbol_id' => $modelSymbol->id,
        'attributes' => ['id', 'name', 'email'],
        'relationships' => [
            ['name' => 'posts', 'type' => 'hasMany', 'related' => 'App\\Models\\Post'],
        ],
    ]);

    $metrics = [
        'source_files' => 5,
        'loc' => 500,
        'classes' => 2,
        'methods' => 1,
        'endpoints' => 1,
        'models' => 1,
        'call_edges' => 3,
    ];

    foreach ($metrics as $key => $value) {
        $run->metrics()->create(['key' => $key, 'value' => $value]);
    }

    Diagram::factory()->for($run)->create([
        'type' => DiagramType::ClassDiagram,
        'source' => "classDiagram\n    class UserController",
    ]);
    Diagram::factory()->for($run)->create([
        'type' => DiagramType::CallGraph,
        'source' => "flowchart TD\n    n1 --> n2",
    ]);
    Diagram::factory()->for($run)->create([
        'type' => DiagramType::Model,
        'source' => "erDiagram\n    USER",
    ]);
    Diagram::factory()->for($run)->create([
        'type' => DiagramType::RouteMap,
        'source' => "flowchart LR\n    n1 --> n2",
    ]);

    OnboardingReport::factory()->for($run)->create();

    return $run;
}

test('a complete run passes the expected props to the dashboard', function () {
    $user = User::factory()->create();
    $repository = Repository::factory()->forUser($user)->create();
    $run = completeRunWithCodeMap($repository);

    $this->actingAs($user)
        ->get(route('runs.show', $run))
        ->assertInertia(fn (Assert $page) => $page
            ->component('runs/Show')
            ->where('run.id', $run->id)
            ->where('run.status', 'complete')
            ->where('run.metrics.classes', 2)
            ->where('run.metrics.endpoints', 1)
            ->where('run.report.available', true)
            ->where('run.previousRunId', null)
            ->has('run.endpoints', 1)
            ->where('run.endpoints.0.httpMethod', 'GET')
            ->where('run.endpoints.0.uri', '/users')
            ->where('run.endpoints.0.handler.name', 'index')
            ->where('run.endpoints.0.middleware', ['web', 'auth'])
            ->has('run.models', 1)
            ->where('run.models.0.name', 'User')
            ->where('run.models.0.attributes', ['id', 'name', 'email'])
            ->where('run.models.0.relationships.0.type', 'hasMany')
            // Heavy Code Map props are deferred (absent from the initial payload).
            ->missing('run.symbols')
            ->missing('run.diagrams')
            ->loadDeferredProps(fn (Assert $reload) => $reload
                ->has('run.symbols.data')
                ->where('run.symbols.total', 3)
                ->has('run.diagrams', 4)
                // Diagrams are ordered by type; 'class' sorts after 'call-graph'.
                ->where('run.diagrams.1.type', 'class')
                ->where('run.diagrams.1.source', "classDiagram\n    class UserController")
            )
        );
});

test('symbols can be searched via a partial reload of the deferred prop', function () {
    $user = User::factory()->create();
    $repository = Repository::factory()->forUser($user)->create();
    $run = completeRunWithCodeMap($repository);

    // Mirror the frontend's in-place reload of the deferred `run.symbols` prop
    // with a search term: an Inertia partial request carrying the query string.
    $version = app(HandleInertiaRequests::class)->version(request());

    $response = $this->actingAs($user)
        ->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) $version,
            'X-Inertia-Partial-Component' => 'runs/Show',
            'X-Inertia-Partial-Data' => 'run.symbols',
        ])
        ->get(route('runs.show', [$run, 'symbolSearch' => 'index']));

    // Partial XHR responses are JSON (not view-embedded), so assert the payload.
    $response->assertOk();

    expect($response->json('props.run.symbols.total'))->toBe(1)
        ->and($response->json('props.run.symbols.data.0.name'))->toBe('index');
});

test('an in-progress run renders status without code-map prop errors', function () {
    $user = User::factory()->create();
    $repository = Repository::factory()->forUser($user)->create();
    $run = AnalysisRun::factory()->for($repository)->create([
        'status' => AnalysisRunStatus::Mapping,
        'commit_sha' => str_repeat('b', 40),
    ]);

    $this->actingAs($user)
        ->get(route('runs.show', $run))
        ->assertInertia(fn (Assert $page) => $page
            ->component('runs/Show')
            ->where('run.status', 'mapping')
            ->where('run.endpoints', [])
            ->where('run.models', [])
            ->where('run.report.available', false)
            // No deferred Code Map props are registered while in progress.
            ->missing('run.symbols')
            ->missing('run.diagrams')
        );
});

test('a failed run exposes its error', function () {
    $user = User::factory()->create();
    $repository = Repository::factory()->forUser($user)->create();
    $run = AnalysisRun::factory()->for($repository)->failed()->create();

    $this->actingAs($user)
        ->get(route('runs.show', $run))
        ->assertInertia(fn (Assert $page) => $page
            ->component('runs/Show')
            ->where('run.status', 'failed')
            ->where('run.error', 'Clone failed: repository not found.')
        );
});

test('rerunning creates a new queued run and dispatches the job', function () {
    Queue::fake();

    $user = User::factory()->create();
    $repository = Repository::factory()->forUser($user)->create();
    $existing = AnalysisRun::factory()->for($repository)->complete()->create();

    $response = $this->actingAs($user)
        ->post(route('repositories.runs.store', $repository));

    $newRun = $repository->analysisRuns()->latest('id')->first();

    expect($newRun->id)->not->toBe($existing->id)
        ->and($newRun->status)->toBe(AnalysisRunStatus::Queued)
        ->and($repository->analysisRuns()->count())->toBe(2);

    $response->assertRedirect(route('runs.show', $newRun));

    Queue::assertPushed(ProcessAnalysisRun::class, function (ProcessAnalysisRun $job) use ($newRun, $user) {
        return $job->analysisRun->is($newRun) && $job->userId === $user->id;
    });
});

test('a non-owner cannot view or rerun another users run', function () {
    Queue::fake();

    $owner = User::factory()->create();
    $intruder = User::factory()->create();
    $repository = Repository::factory()->forUser($owner)->create();
    $run = completeRunWithCodeMap($repository);

    $this->actingAs($intruder)->get(route('runs.show', $run))->assertForbidden();
    $this->actingAs($intruder)->get(route('runs.comparison', $run))->assertForbidden();
    $this->actingAs($intruder)->post(route('repositories.runs.store', $repository))->assertForbidden();

    Queue::assertNothingPushed();
});
