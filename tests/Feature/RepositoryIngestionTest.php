<?php

use App\Contracts\SourceFetcher;
use App\Enums\AnalysisRunStatus;
use App\Jobs\ProcessAnalysisRun;
use App\Models\AnalysisRun;
use App\Models\Repository;
use App\Models\User;
use App\Services\CallGraphBuilder;
use App\Services\GitSourceFetcher;
use App\Services\StaticAnalyzer;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FakeSourceFetcher;

test('submitting a valid URL creates a queued run and dispatches the job', function () {
    Queue::fake();

    $user = User::factory()->create();

    $response = $this->actingAs($user)
        ->post(route('repositories.store'), [
            'url' => 'https://github.com/laravel/framework',
            'ref' => 'main',
        ]);

    $repository = Repository::query()->ownedBy($user)->sole();

    expect($repository->url)->toBe('https://github.com/laravel/framework')
        ->and($repository->default_ref)->toBe('main')
        ->and($repository->last_accessed_at)->not->toBeNull();

    $run = $repository->analysisRuns()->sole();

    $response->assertRedirect(route('runs.show', $run));

    expect($run->status)->toBe(AnalysisRunStatus::Queued)
        ->and($run->ref)->toBe('main')
        ->and($run->commit_sha)->toBeNull();

    Queue::assertPushed(ProcessAnalysisRun::class, function (ProcessAnalysisRun $job) use ($run, $user) {
        return $job->analysisRun->is($run) && $job->userId === $user->id;
    });
});

test('an invalid URL is rejected without creating a repository', function () {
    Queue::fake();

    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('repositories.store'), ['url' => 'https://gitlab.com/foo/bar'])
        ->assertSessionHasErrors('url');

    expect(Repository::query()->count())->toBe(0);
    Queue::assertNothingPushed();
});

test('running the job pins the commit, reads the source, and completes the run', function () {
    $user = User::factory()->create();
    $repository = Repository::factory()->forUser($user)->create();
    $run = AnalysisRun::factory()->for($repository)->create([
        'status' => AnalysisRunStatus::Queued,
        'commit_sha' => null,
    ]);

    $fetcher = new FakeSourceFetcher(commitSha: 'deadbeef00000000000000000000000000000000');

    (new ProcessAnalysisRun($run, $user->id))->handle($fetcher, app(StaticAnalyzer::class), app(CallGraphBuilder::class));

    $run->refresh();

    expect($fetcher->calls)->toBe(1)
        ->and($run->status)->toBe(AnalysisRunStatus::Complete)
        ->and($run->commit_sha)->toBe('deadbeef00000000000000000000000000000000')
        ->and($run->started_at)->not->toBeNull()
        ->and($run->finished_at)->not->toBeNull()
        ->and($run->error)->toBeNull();
});

test('a fetch failure marks the run failed with a readable error', function () {
    $user = User::factory()->create();
    $repository = Repository::factory()->forUser($user)->create();
    $run = AnalysisRun::factory()->for($repository)->create([
        'status' => AnalysisRunStatus::Queued,
        'commit_sha' => null,
    ]);

    $fetcher = FakeSourceFetcher::failing('Repository not found or is private.');

    (new ProcessAnalysisRun($run, $user->id))->handle($fetcher, app(StaticAnalyzer::class), app(CallGraphBuilder::class));

    $run->refresh();

    expect($run->status)->toBe(AnalysisRunStatus::Failed)
        ->and($run->error)->toBe('Repository not found or is private.')
        ->and($run->commit_sha)->toBeNull()
        ->and($run->finished_at)->not->toBeNull();
});

test('resubmitting a known URL reuses the repository and bumps recency', function () {
    Queue::fake();

    $user = User::factory()->create();
    $repository = Repository::factory()->forUser($user)->create([
        'url' => 'https://github.com/laravel/framework',
        'last_accessed_at' => now()->subDay(),
    ]);

    $originalAccessedAt = $repository->last_accessed_at;

    $response = $this->actingAs($user)
        ->post(route('repositories.store'), [
            'url' => 'https://github.com/laravel/framework.git',
            'ref' => 'develop',
        ]);

    $newRun = $repository->analysisRuns()->latest('id')->first();
    $response->assertRedirect(route('runs.show', $newRun));

    expect(Repository::query()->ownedBy($user)->count())->toBe(1);

    $repository->refresh();

    expect($repository->default_ref)->toBe('develop')
        ->and($repository->last_accessed_at->gt($originalAccessedAt))->toBeTrue()
        ->and($repository->analysisRuns()->count())->toBe(1);
});

test('a same-commit resubmit yields a real complete run, never an empty one', function () {
    // OQ-7: the old cache short-circuit produced an *empty* complete Run (no Code
    // Map, no report). It was removed (see ProcessAnalysisRun): the same commit is
    // recomputed deterministically, so a resubmit is still `complete` but with a
    // real Code Map and a persisted Onboarding Report.
    $user = User::factory()->create();
    $repository = Repository::factory()->forUser($user)->create();

    AnalysisRun::factory()->for($repository)->complete()->create([
        'commit_sha' => 'cafebabe00000000000000000000000000000000',
    ]);

    $newRun = AnalysisRun::factory()->for($repository)->create([
        'status' => AnalysisRunStatus::Queued,
        'commit_sha' => null,
    ]);

    $fetcher = new FakeSourceFetcher(commitSha: 'cafebabe00000000000000000000000000000000');

    (new ProcessAnalysisRun($newRun, $user->id))->handle($fetcher, app(StaticAnalyzer::class), app(CallGraphBuilder::class));

    $newRun->refresh();

    expect($newRun->status)->toBe(AnalysisRunStatus::Complete)
        ->and($newRun->commit_sha)->toBe('cafebabe00000000000000000000000000000000')
        ->and($newRun->finished_at)->not->toBeNull()
        ->and($newRun->symbols()->count())->toBeGreaterThan(0)
        ->and($newRun->onboardingReport)->not->toBeNull();
});

test('the git source fetcher is bound by default', function () {
    expect(app(SourceFetcher::class))->toBeInstanceOf(GitSourceFetcher::class);
});
