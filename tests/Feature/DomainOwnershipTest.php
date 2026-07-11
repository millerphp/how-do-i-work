<?php

use App\Models\AnalysisRun;
use App\Models\Repository;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

test('ownedBy scope returns only the given users repositories', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();

    Repository::factory()->count(2)->forUser($owner)->create();
    Repository::factory()->forUser($other)->create();

    expect(Repository::ownedBy($owner)->count())->toBe(2)
        ->and(Repository::ownedBy($other)->count())->toBe(1);
});

test('the repository policy allows the owner and denies a non-owner', function () {
    $owner = User::factory()->create();
    $nonOwner = User::factory()->create();
    $repository = Repository::factory()->forUser($owner)->create();

    expect(Gate::forUser($owner)->allows('view', $repository))->toBeTrue()
        ->and(Gate::forUser($owner)->allows('update', $repository))->toBeTrue()
        ->and(Gate::forUser($owner)->allows('delete', $repository))->toBeTrue()
        ->and(Gate::forUser($nonOwner)->allows('view', $repository))->toBeFalse()
        ->and(Gate::forUser($nonOwner)->allows('delete', $repository))->toBeFalse();
});

test('authorizing a repository through a route returns 403 for a non-owner', function () {
    Route::middleware('web')->get('/_test/repositories/{repository}', function (int $repository) {
        Gate::authorize('view', Repository::findOrFail($repository));

        return 'ok';
    });

    $owner = User::factory()->create();
    $nonOwner = User::factory()->create();
    $repository = Repository::factory()->forUser($owner)->create();

    $this->actingAs($owner)->get("/_test/repositories/{$repository->id}")->assertOk();
    $this->actingAs($nonOwner)->get("/_test/repositories/{$repository->id}")->assertForbidden();
});

test('analysis run ownership resolves through its repository', function () {
    $owner = User::factory()->create();
    $nonOwner = User::factory()->create();
    $run = AnalysisRun::factory()->for(Repository::factory()->forUser($owner))->create();

    expect($run->owner()->is($owner))->toBeTrue()
        ->and(Gate::forUser($owner)->allows('view', $run))->toBeTrue()
        ->and(Gate::forUser($owner)->allows('update', $run))->toBeTrue()
        ->and(Gate::forUser($nonOwner)->allows('view', $run))->toBeFalse();
});
