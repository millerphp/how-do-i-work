<?php

use App\Enums\DiagramType;
use App\Enums\SymbolKind;
use App\Models\AnalysisRun;
use App\Models\AnalyzedModel;
use App\Models\CallEdge;
use App\Models\Diagram;
use App\Models\Endpoint;
use App\Models\Symbol;
use App\Services\Diagrams\CallGraphDiagramGenerator;
use App\Services\Diagrams\DiagramGenerator;
use Illuminate\Support\Collection;

/**
 * Generate all Diagrams for a fresh Run and return them keyed by type.
 *
 * @return Collection<string, Diagram>
 */
function generateDiagramsFor(AnalysisRun $run): Collection
{
    app(DiagramGenerator::class)->generate($run);

    return $run->diagrams()->get()->keyBy(fn (Diagram $diagram): string => $diagram->type->value);
}

/**
 * A Symbol on the given Run with an explicit fully-qualified name.
 *
 * @param  array<string, mixed>  $overrides
 */
function symbolOn(AnalysisRun $run, string $fqn, array $overrides = []): Symbol
{
    return Symbol::factory()->for($run, 'analysisRun')->create(array_merge([
        'fully_qualified_name' => $fqn,
        'name' => class_basename($fqn),
    ], $overrides));
}

it('renders a class diagram with inheritance, realization, and trait relations', function () {
    $run = AnalysisRun::factory()->create();
    Symbol::factory()->for($run, 'analysisRun')->classSymbol()->create([
        'fully_qualified_name' => 'App\\Models\\Post',
        'name' => 'Post',
    ]);

    $diagram = generateDiagramsFor($run)->get('class');

    expect($diagram)->not->toBeNull()
        ->and($diagram->type)->toBe(DiagramType::ClassDiagram)
        ->and($diagram->truncated)->toBeFalse();

    expect($diagram->source)
        ->toStartWith('classDiagram')
        ->toContain('App\\Models\\Post')
        ->toContain('App\\Models\\Model')
        ->toContain('<|--')  // extends -> inheritance
        ->toContain('<|..')  // implements -> realization
        ->toContain(': uses'); // uses_traits -> dependency
});

it('renders a call-graph flowchart encoding resolution kinds and residue', function () {
    $run = AnalysisRun::factory()->create();
    $caller = Symbol::factory()->for($run, 'analysisRun')->method()->create();
    $callee = Symbol::factory()->for($run, 'analysisRun')->method()->create();

    CallEdge::factory()->for($run, 'analysisRun')->direct()->create([
        'caller_symbol_id' => $caller->id,
        'callee_symbol_id' => $callee->id,
    ]);
    CallEdge::factory()->for($run, 'analysisRun')->polymorphic()->create([
        'caller_symbol_id' => $caller->id,
        'callee_symbol_id' => $callee->id,
    ]);
    CallEdge::factory()->for($run, 'analysisRun')->unresolved()->create([
        'caller_symbol_id' => $caller->id,
    ]);
    CallEdge::factory()->for($run, 'analysisRun')->external()->create([
        'caller_symbol_id' => $caller->id,
    ]);

    $diagram = generateDiagramsFor($run)->get('call-graph');

    expect($diagram->source)
        ->toStartWith('flowchart TD')
        ->toContain('-->')
        ->toContain('polymorphic')
        ->toContain('unresolvedCalls')
        ->toContain('externalCalls');
    expect($diagram->truncated)->toBeFalse();
});

it('renders a model erDiagram with attributes and relationships', function () {
    $run = AnalysisRun::factory()->create();
    $backing = symbolOn($run, 'App\\Models\\User');
    AnalyzedModel::factory()->for($run, 'analysisRun')->create([
        'symbol_id' => $backing->id,
        'attributes' => ['id', 'email_address'],
        'relationships' => [
            ['name' => 'posts', 'type' => 'hasMany', 'related' => 'App\\Models\\Post'],
        ],
    ]);

    $diagram = generateDiagramsFor($run)->get('model');

    expect($diagram->source)
        ->toStartWith('erDiagram')
        ->toContain('App\\Models\\User')
        ->toContain('string id')
        ->toContain('string email_address')
        ->toContain('||--o{')
        ->toContain('"hasMany"');
});

it('renders a route-map linking endpoints to handlers and leaving closures unlinked', function () {
    $run = AnalysisRun::factory()->create();
    $handler = symbolOn($run, 'App\\Http\\Controllers\\UserController', ['kind' => SymbolKind::Method]);

    Endpoint::factory()->for($run, 'analysisRun')->create([
        'http_method' => 'GET',
        'uri' => '/users',
        'handler_symbol_id' => $handler->id,
    ]);
    Endpoint::factory()->for($run, 'analysisRun')->closure()->create([
        'http_method' => 'POST',
        'uri' => '/webhook',
    ]);

    $diagram = generateDiagramsFor($run)->get('route-map');

    expect($diagram->source)
        ->toStartWith('flowchart LR')
        ->toContain('GET /users')
        ->toContain('App\\Http\\Controllers\\UserController')
        ->toContain('-->')          // linked handler
        ->toContain('POST /webhook'); // closure endpoint still present...

    // ...but the closure endpoint is not linked to any handler node.
    $webhookNode = collect(explode("\n", $diagram->source))
        ->first(fn (string $line): bool => str_contains($line, 'POST /webhook'));
    $nodeId = trim(explode('[', (string) $webhookNode)[0]);
    expect($diagram->source)->not->toContain("{$nodeId} -->");
});

it('escapes Mermaid-special characters in Symbol names so the source parses', function () {
    $run = AnalysisRun::factory()->create();
    symbolOn($run, 'App\\Weird\\Va"lue[X]');

    $diagram = generateDiagramsFor($run)->get('class');

    expect($diagram->source)
        ->toStartWith('classDiagram')
        ->toContain('#quot;')           // the raw quote was escaped
        ->toContain('Va#quot;lue[X]');  // bracket kept inside the quoted label
    // No raw double-quote survived except the label delimiters themselves.
    expect(substr_count($diagram->source, '"') % 2)->toBe(0);
});

it('caps a large call graph and records the omission', function () {
    $run = AnalysisRun::factory()->create();
    $caller = Symbol::factory()->for($run, 'analysisRun')->method()->create();
    $callee = Symbol::factory()->for($run, 'analysisRun')->method()->create();

    CallEdge::factory()
        ->count(CallGraphDiagramGenerator::MAX_EDGES + 5)
        ->for($run, 'analysisRun')
        ->direct()
        ->create([
            'caller_symbol_id' => $caller->id,
            'callee_symbol_id' => $callee->id,
        ]);

    $diagram = generateDiagramsFor($run)->get('call-graph');

    expect($diagram->truncated)->toBeTrue()
        ->and($diagram->omitted_note)->not->toBeEmpty()
        ->and($diagram->omitted_note)->toContain('omitted');
});

it('produces valid placeholder diagrams for an empty Run', function () {
    $run = AnalysisRun::factory()->create();

    $diagrams = generateDiagramsFor($run);

    expect($diagrams)->toHaveCount(4);
    expect($diagrams->get('class')->source)->toStartWith('classDiagram');
    expect($diagrams->get('call-graph')->source)->toStartWith('flowchart TD');
    expect($diagrams->get('model')->source)->toStartWith('erDiagram');
    expect($diagrams->get('route-map')->source)->toStartWith('flowchart LR');

    $diagrams->each(fn (Diagram $diagram) => expect($diagram->truncated)->toBeFalse());
});

it('is idempotent across re-runs, keeping one Diagram per type', function () {
    $run = AnalysisRun::factory()->create();
    symbolOn($run, 'App\\Models\\User');

    app(DiagramGenerator::class)->generate($run);
    app(DiagramGenerator::class)->generate($run);

    expect($run->diagrams()->count())->toBe(4)
        ->and($run->diagrams()->where('type', DiagramType::ClassDiagram)->count())->toBe(1);
});
