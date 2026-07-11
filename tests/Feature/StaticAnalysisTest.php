<?php

use App\Enums\AnalysisRunStatus;
use App\Enums\SymbolKind;
use App\Enums\Visibility;
use App\Jobs\ProcessAnalysisRun;
use App\Models\AnalysisRun;
use App\Models\Repository;
use App\Models\User;
use App\Services\CallGraphBuilder;
use App\Services\StaticAnalyzer;
use Tests\Support\FakeSourceFetcher;

test('analyzing a source tree persists source files and symbols with relationships', function () {
    $run = AnalysisRun::factory()->for(Repository::factory())->create([
        'status' => AnalysisRunStatus::Reading,
    ]);

    app(StaticAnalyzer::class)->analyze($run, analysisTreePath());

    // One Source File per .php file, including the unparseable one.
    expect($run->sourceFiles()->count())->toBe(7);

    $post = $run->symbols()->where('fully_qualified_name', 'App\Blog\Post')->sole();

    expect($post->kind)->toBe(SymbolKind::ClassKind)
        ->and($post->namespace)->toBe('App\Blog')
        ->and($post->extends)->toBe('App\Models\Model')
        ->and($post->implements)->toBe(['App\Blog\Publishable'])
        ->and($post->uses_traits)->toBe(['App\Blog\Timestamps']);

    $publish = $run->symbols()->where('fully_qualified_name', 'App\Blog\Post::publish')->sole();

    expect($publish->kind)->toBe(SymbolKind::Method)
        ->and($publish->visibility)->toBe(Visibility::Public)
        ->and($publish->parent_symbol_id)->toBe($post->id);
});

test('an unparseable file records a gap without aborting extraction of the rest', function () {
    $run = AnalysisRun::factory()->for(Repository::factory())->create();

    $result = app(StaticAnalyzer::class)->analyze($run, analysisTreePath());

    expect($result->gaps)->not->toBeEmpty()
        ->and($result->gaps[0]->path)->toBe('src/Broken.php')
        ->and($run->symbols()->where('fully_qualified_name', 'App\Blog\Broken')->exists())->toBeFalse()
        ->and($run->symbols()->where('fully_qualified_name', 'App\Blog\Page')->exists())->toBeTrue();
});

test('the job parses the tree, persists the code map, and completes the run', function () {
    $user = User::factory()->create();
    $repository = Repository::factory()->forUser($user)->create();
    $run = AnalysisRun::factory()->for($repository)->create([
        'status' => AnalysisRunStatus::Queued,
        'commit_sha' => null,
    ]);

    $fetcher = new FakeSourceFetcher(path: analysisTreePath());

    (new ProcessAnalysisRun($run, $user->id))->handle($fetcher, app(StaticAnalyzer::class), app(CallGraphBuilder::class));

    $run->refresh();

    expect($run->status)->toBe(AnalysisRunStatus::Complete)
        ->and($run->sourceFiles()->count())->toBeGreaterThan(0)
        ->and($run->symbols()->where('kind', SymbolKind::ClassKind)->count())->toBeGreaterThan(0);
});
