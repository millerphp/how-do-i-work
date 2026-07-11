<?php

use App\Enums\AnalysisRunStatus;
use App\Enums\SymbolKind;
use App\Models\AnalysisRun;
use App\Models\Repository;
use App\Models\Symbol;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * A complete Run carrying the given symbol FQNs and a `classes` metric.
 *
 * @param  list<string>  $symbolFqns
 */
function completeRunWithSymbols(Repository $repository, array $symbolFqns, int $classes): AnalysisRun
{
    $run = AnalysisRun::factory()->for($repository)->complete()->create();

    foreach ($symbolFqns as $fqn) {
        Symbol::factory()->for($run)->create([
            'kind' => SymbolKind::ClassKind,
            'name' => class_basename($fqn),
            'fully_qualified_name' => $fqn,
        ]);
    }

    $run->metrics()->create(['key' => 'classes', 'value' => $classes]);

    return $run;
}

test('the comparison defaults to the latest complete run vs the previous complete run', function () {
    $user = User::factory()->create();
    $repository = Repository::factory()->forUser($user)->create();

    $base = completeRunWithSymbols($repository, ['App\\A', 'App\\B'], 2);
    $head = completeRunWithSymbols($repository, ['App\\A', 'App\\C'], 3);

    $this->actingAs($user)
        ->get(route('runs.comparison', $head))
        ->assertInertia(fn (Assert $page) => $page
            ->component('runs/Comparison')
            ->where('selectedBaseId', $base->id)
            ->where('selectedHeadId', $head->id)
            ->has('availableRuns', 2)
            ->where('comparison.baseRunId', $base->id)
            ->where('comparison.headRunId', $head->id)
            ->has('comparison.symbolChanges.added', 1)
            ->where('comparison.symbolChanges.added.0.fqn', 'App\\C')
            ->has('comparison.symbolChanges.removed', 1)
            ->where('comparison.symbolChanges.removed.0.fqn', 'App\\B')
            ->where('comparison.metricDeltas.classes', 1)
        );
});

test('the comparison honors explicit base and head query parameters', function () {
    $user = User::factory()->create();
    $repository = Repository::factory()->forUser($user)->create();

    $first = completeRunWithSymbols($repository, ['App\\A'], 1);
    $second = completeRunWithSymbols($repository, ['App\\A', 'App\\B'], 2);

    $this->actingAs($user)
        ->get(route('runs.comparison', [$second, 'base' => $first->id, 'head' => $second->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('comparison.baseRunId', $first->id)
            ->where('comparison.headRunId', $second->id)
            ->where('comparison.metricDeltas.classes', 1)
        );
});

test('the comparison rejects a non-complete run in the pair', function () {
    $user = User::factory()->create();
    $repository = Repository::factory()->forUser($user)->create();

    $complete = completeRunWithSymbols($repository, ['App\\A'], 1);
    $inProgress = AnalysisRun::factory()->for($repository)->create([
        'status' => AnalysisRunStatus::Mapping,
    ]);

    $this->actingAs($user)
        ->get(route('runs.comparison', [$complete, 'base' => $inProgress->id, 'head' => $complete->id]))
        ->assertNotFound();
});

test('the comparison rejects a run from a different repository', function () {
    $user = User::factory()->create();
    $repository = Repository::factory()->forUser($user)->create();
    $otherRepository = Repository::factory()->forUser($user)->create();

    $head = completeRunWithSymbols($repository, ['App\\A'], 1);
    $foreign = completeRunWithSymbols($otherRepository, ['App\\A'], 1);

    $this->actingAs($user)
        ->get(route('runs.comparison', [$head, 'base' => $foreign->id, 'head' => $head->id]))
        ->assertNotFound();
});

test('a repository with a single complete run has no default comparison', function () {
    $user = User::factory()->create();
    $repository = Repository::factory()->forUser($user)->create();

    $only = completeRunWithSymbols($repository, ['App\\A'], 1);

    $this->actingAs($user)
        ->get(route('runs.comparison', $only))
        ->assertInertia(fn (Assert $page) => $page
            ->component('runs/Comparison')
            ->where('comparison', null)
            ->has('availableRuns', 1)
        );
});
