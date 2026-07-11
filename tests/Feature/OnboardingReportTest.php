<?php

use App\Models\AnalysisRun;
use App\Models\AnalyzedModel;
use App\Models\CallEdge;
use App\Models\Endpoint;
use App\Models\OnboardingReport;
use App\Models\Repository;
use App\Models\Symbol;
use App\Models\User;
use App\Services\Diagrams\DiagramGenerator;
use App\Services\MetricsCalculator;
use App\Services\ReportGenerator;
use App\Support\ParseGap;
use App\Support\StaticAnalysisResult;
use App\Support\SymbolTable;
use App\Support\TypeIndex;

/**
 * Build a small Code Map on the Run, compute its Metrics and Diagrams, then
 * generate the Onboarding Report. Returns the persisted report's markdown.
 */
function generateReportFor(AnalysisRun $run, StaticAnalysisResult $analysis): string
{
    $postClass = Symbol::factory()->for($run, 'analysisRun')->classSymbol()->create([
        'fully_qualified_name' => 'App\\Models\\Post',
        'name' => 'Post',
    ]);

    $handler = Symbol::factory()->for($run, 'analysisRun')->method()->create([
        'fully_qualified_name' => 'App\\Http\\Controllers\\PostController::index',
        'name' => 'index',
    ]);

    Endpoint::factory()->for($run, 'analysisRun')->create([
        'http_method' => 'GET',
        'uri' => '/posts',
        'handler_symbol_id' => $handler->id,
        'middleware' => ['web', 'auth'],
    ]);

    AnalyzedModel::factory()->for($run, 'analysisRun')->create([
        'symbol_id' => $postClass->id,
        'attributes' => ['id', 'title'],
        'relationships' => [
            ['name' => 'comments', 'type' => 'hasMany', 'related' => 'App\\Models\\Comment'],
        ],
    ]);

    CallEdge::factory()->for($run, 'analysisRun')->direct()->create([
        'caller_symbol_id' => $handler->id,
        'callee_symbol_id' => $handler->id,
    ]);

    CallEdge::factory()->for($run, 'analysisRun')->unresolved()->create([
        'caller_symbol_id' => $handler->id,
        'call_site_path' => 'app/Http/Controllers/PostController.php',
        'call_site_line' => 42,
    ]);

    app(MetricsCalculator::class)->calculate($run);
    app(DiagramGenerator::class)->generate($run);
    app(ReportGenerator::class)->generate($run, $analysis);

    return $run->onboardingReport()->sole()->markdown;
}

/**
 * A minimal in-memory analysis result carrying optional gaps and notes.
 *
 * @param  list<string>  $notes
 */
function analysisWith(?ParseGap $gap = null, array $notes = []): StaticAnalysisResult
{
    return new StaticAnalysisResult(
        symbolTable: new SymbolTable,
        typeIndex: new TypeIndex,
        gaps: $gap === null ? [] : [$gap],
        routeFiles: [],
        notes: $notes,
    );
}

it('compiles the report with every required section and the headline metrics', function () {
    $run = AnalysisRun::factory()->complete()->create();

    $markdown = generateReportFor($run, analysisWith());

    expect($markdown)
        ->toContain('# Onboarding Report — ')
        ->toContain('- Repository: '.$run->repository->url)
        ->toContain('- Ref: '.$run->ref)
        ->toContain('Commit: '.$run->commit_sha)
        ->toContain('## At a glance')
        ->toContain('## Architecture')
        ->toContain('## Endpoints')
        ->toContain('## Models')
        ->toContain('## Call Graph')
        ->toContain('## Known Gaps');

    // Headline metrics table rows with the computed values.
    expect($markdown)
        ->toContain('| Classes | 1 |')
        ->toContain('| Endpoints | 1 |')
        ->toContain('| Models | 1 |');
});

it('embeds each diagram as a fenced mermaid block matching the persisted source', function () {
    $run = AnalysisRun::factory()->complete()->create();

    $markdown = generateReportFor($run, analysisWith());

    expect($markdown)->toContain('```mermaid');
    expect(substr_count($markdown, '```mermaid'))->toBe(4); // class, route-map, model, call-graph

    $classSource = $run->diagrams()->where('type', 'class')->sole()->source;

    expect($classSource)->toStartWith('classDiagram');
    expect($markdown)
        ->toContain("```mermaid\n".$classSource."\n```")
        ->toContain('App\\Models\\Post');
});

it('renders per-model attributes and endpoint rows', function () {
    $run = AnalysisRun::factory()->complete()->create();

    $markdown = generateReportFor($run, analysisWith());

    expect($markdown)
        ->toContain('### App\\Models\\Post')
        ->toContain('Attributes: id, title')
        ->toContain('hasMany')
        ->toContain('| GET | /posts | App\\Http\\Controllers\\PostController::index | web, auth |');
});

it('lists parse gaps, framework notes, and enumerated unresolved calls in Known Gaps', function () {
    $run = AnalysisRun::factory()->complete()->create();

    $analysis = analysisWith(
        gap: new ParseGap('src/Broken.php', 12, 'Syntax error, unexpected token'),
        notes: ['No supported framework detected — no endpoints or models were extracted.'],
    );

    $markdown = generateReportFor($run, $analysis);

    expect($markdown)
        // parse gap file:line + message
        ->toContain('src/Broken.php:12 — Syntax error, unexpected token')
        // framework note
        ->toContain('No supported framework detected')
        // enumerated unresolved call site (file:line)
        ->toContain('app/Http/Controllers/PostController.php:42')
        // standing static-analysis-limits statement (ADR-0001)
        ->toContain('ADR-0001')
        ->toContain('never by executing the code');
});

it('produces a valid report for an empty Run that states nothing was found', function () {
    $run = AnalysisRun::factory()->complete()->create();

    app(MetricsCalculator::class)->calculate($run);
    app(DiagramGenerator::class)->generate($run);
    app(ReportGenerator::class)->generate($run, analysisWith());

    $markdown = $run->onboardingReport()->sole()->markdown;

    expect($markdown)
        ->toContain('## Known Gaps')
        ->toContain('No HTTP endpoints were found.')
        ->toContain('No data models were found.')
        ->toContain('None — every source file parsed cleanly.')
        ->toContain('None — every resolvable call site was resolved.');
});

it('is idempotent, keeping one report per run', function () {
    $run = AnalysisRun::factory()->complete()->create();

    app(MetricsCalculator::class)->calculate($run);
    app(DiagramGenerator::class)->generate($run);
    app(ReportGenerator::class)->generate($run, analysisWith());
    app(ReportGenerator::class)->generate($run, analysisWith());

    expect($run->onboardingReport()->count())->toBe(1);
});

it('downloads the stored markdown as a .md file for the owner', function () {
    $user = User::factory()->create();
    $repository = Repository::factory()->forUser($user)->create();
    $run = AnalysisRun::factory()->for($repository)->complete()->create([
        'commit_sha' => 'abc123def4560000000000000000000000000000',
    ]);
    OnboardingReport::factory()->for($run, 'analysisRun')->create([
        'markdown' => "# Onboarding Report — owner/repo\n\n## At a glance\n",
    ]);

    $response = $this->actingAs($user)->get(route('runs.report', $run));

    $response->assertSuccessful();
    expect($response->headers->get('content-type'))->toContain('text/markdown');
    expect($response->headers->get('content-disposition'))
        ->toContain('attachment')
        ->toContain('.md');
    expect($response->streamedContent())->toContain('# Onboarding Report — owner/repo');
});

it('forbids a non-owner from downloading the report', function () {
    $owner = User::factory()->create();
    $stranger = User::factory()->create();
    $repository = Repository::factory()->forUser($owner)->create();
    $run = AnalysisRun::factory()->for($repository)->complete()->create();
    OnboardingReport::factory()->for($run, 'analysisRun')->create();

    $this->actingAs($stranger)->get(route('runs.report', $run))->assertForbidden();
});

it('404s when the run has no compiled report yet', function () {
    $user = User::factory()->create();
    $repository = Repository::factory()->forUser($user)->create();
    $run = AnalysisRun::factory()->for($repository)->create();

    $this->actingAs($user)->get(route('runs.report', $run))->assertNotFound();
});
