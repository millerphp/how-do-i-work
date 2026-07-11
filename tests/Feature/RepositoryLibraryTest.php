<?php

use App\Enums\AnalysisRunStatus;
use App\Models\AnalysisRun;
use App\Models\Repository;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to login from the library', function () {
    $this->get(route('library'))->assertRedirect(route('login'));
});

test('the library lists only the users repositories ordered by recency', function () {
    $user = User::factory()->create();

    $older = Repository::factory()->forUser($user)->create([
        'url' => 'https://github.com/owner/older',
        'last_accessed_at' => now()->subDays(3),
    ]);
    $newer = Repository::factory()->forUser($user)->create([
        'url' => 'https://github.com/owner/newer',
        'last_accessed_at' => now()->subHour(),
    ]);

    AnalysisRun::factory()->for($newer)->complete()->create();

    $this->actingAs($user)
        ->get(route('library'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('Library')
            ->has('repositories', 2)
            ->where('repositories.0.name', 'owner/newer')
            ->where('repositories.0.latestRun.status', AnalysisRunStatus::Complete->value)
            ->where('repositories.1.name', 'owner/older')
            ->where('repositories.1.latestRun', null),
        );
});

test('the empty state renders for a user with no repositories', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('library'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('Library')
            ->has('repositories', 0),
        );
});

test('the library never shows another users repositories', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    Repository::factory()->forUser($other)->create([
        'url' => 'https://github.com/other/secret',
    ]);

    $this->actingAs($user)
        ->get(route('library'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('Library')
            ->has('repositories', 0),
        );
});
