<?php

use App\Enums\AnalysisRunStatus;
use App\Jobs\ProcessAnalysisRun;
use App\Models\AnalysisRun;
use App\Models\Repository;
use App\Models\User;
use App\Services\CallGraphBuilder;
use App\Services\FrameworkExtractor;
use App\Services\StaticAnalyzer;
use App\Support\StaticAnalysisResult;
use Tests\Support\FakeSourceFetcher;

/**
 * Absolute path to the committed Laravel fixture repo used by the M6 tests.
 */
function laravelRepoPath(): string
{
    return __DIR__.'/../Support/fixtures/laravel-repo';
}

/**
 * Analyze the Laravel fixture repo and run framework extraction against a fresh
 * Run, persisting its Endpoints and Models.
 *
 * @return array{0: AnalysisRun, 1: StaticAnalysisResult}
 */
function extractLaravelRepo(): array
{
    $run = AnalysisRun::factory()->for(Repository::factory())->create([
        'status' => AnalysisRunStatus::Mapping,
    ]);

    $analysis = app(StaticAnalyzer::class)->analyze($run, laravelRepoPath());
    app(FrameworkExtractor::class)->extract($run, $analysis, laravelRepoPath());

    return [$run, $analysis];
}

test('no supported framework detected records a note and extracts nothing', function () {
    $run = AnalysisRun::factory()->for(Repository::factory())->create();

    // The analysis-tree fixture has no composer.json / artisan / Illuminate base.
    $analysis = app(StaticAnalyzer::class)->analyze($run, analysisTreePath());
    app(FrameworkExtractor::class)->extract($run, $analysis, analysisTreePath());

    expect($run->endpoints()->count())->toBe(0)
        ->and($run->analyzedModels()->count())->toBe(0)
        ->and($analysis->notes)->toContain('No supported framework detected — no endpoints or models were extracted.');
});

test('the job extracts and persists endpoints and models for a laravel repo and completes the run', function () {
    $user = User::factory()->create();
    $repository = Repository::factory()->forUser($user)->create();
    $run = AnalysisRun::factory()->for($repository)->create([
        'status' => AnalysisRunStatus::Queued,
        'commit_sha' => null,
    ]);

    $fetcher = new FakeSourceFetcher(path: laravelRepoPath());

    (new ProcessAnalysisRun($run, $user->id))->handle(
        $fetcher,
        app(StaticAnalyzer::class),
        app(CallGraphBuilder::class),
        app(FrameworkExtractor::class),
    );

    $run->refresh();

    expect($run->status)->toBe(AnalysisRunStatus::Complete)
        ->and($run->endpoints()->count())->toBeGreaterThan(0)
        ->and($run->analyzedModels()->count())->toBe(3) // Post, Comment, User (abstract BaseModel skipped)
        ->and($run->metrics()->count())->toBe(16)        // M7 wired into the job
        ->and($run->diagrams()->count())->toBe(4)        // M8 wired into the job (class/call-graph/model/route-map)
        ->and($run->onboardingReport)->not->toBeNull();  // M9 wired into the job
});
