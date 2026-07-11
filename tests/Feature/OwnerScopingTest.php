<?php

use App\Concerns\BelongsToUser;
use App\Models\User;
use App\Policies\OwnedResourcePolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * Throwaway fixture model exercising the owner-scoping convention. No real
 * migration exists (domain models are M2); the backing table is created inside
 * the RefreshDatabase transaction below — SQLite supports transactional DDL, so
 * it is rolled back after each test.
 */
class OwnedFixture extends Model
{
    use BelongsToUser;

    protected $table = 'owned_fixtures';

    /** @var list<string> */
    protected $fillable = ['user_id', 'name'];
}

/**
 * Empty concrete policy — proves an M2 policy only needs to extend the base.
 */
class OwnedFixturePolicy extends OwnedResourcePolicy {}

beforeEach(function () {
    Schema::create('owned_fixtures', function (Blueprint $table) {
        $table->id();
        $table->foreignId('user_id');
        $table->string('name')->nullable();
        $table->timestamps();
    });

    Gate::policy(OwnedFixture::class, OwnedFixturePolicy::class);
});

test('the owner can view, update, and delete their record', function () {
    $owner = User::factory()->create();
    $resource = OwnedFixture::create(['user_id' => $owner->id, 'name' => 'mine']);

    expect(Gate::forUser($owner)->allows('view', $resource))->toBeTrue()
        ->and(Gate::forUser($owner)->allows('update', $resource))->toBeTrue()
        ->and(Gate::forUser($owner)->allows('delete', $resource))->toBeTrue()
        ->and(Gate::forUser($owner)->allows('viewAny', OwnedFixture::class))->toBeTrue()
        ->and(Gate::forUser($owner)->allows('create', OwnedFixture::class))->toBeTrue();
});

test('the policy denies a non-owner', function () {
    $owner = User::factory()->create();
    $nonOwner = User::factory()->create();
    $resource = OwnedFixture::create(['user_id' => $owner->id, 'name' => 'mine']);

    expect(Gate::forUser($nonOwner)->allows('view', $resource))->toBeFalse()
        ->and(Gate::forUser($nonOwner)->allows('update', $resource))->toBeFalse()
        ->and(Gate::forUser($nonOwner)->allows('delete', $resource))->toBeFalse();
});

test('authorizing a non-owner through a route returns a 403', function () {
    Route::middleware('web')->get('/_test/owned-fixtures/{fixture}', function (int $fixture) {
        Gate::authorize('view', OwnedFixture::findOrFail($fixture));

        return 'ok';
    });

    $owner = User::factory()->create();
    $nonOwner = User::factory()->create();
    $resource = OwnedFixture::create(['user_id' => $owner->id, 'name' => 'mine']);

    $this->actingAs($owner)
        ->get("/_test/owned-fixtures/{$resource->id}")
        ->assertOk();

    $this->actingAs($nonOwner)
        ->get("/_test/owned-fixtures/{$resource->id}")
        ->assertForbidden();
});

test('ownedBy scope returns only the calling users rows', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();

    OwnedFixture::create(['user_id' => $owner->id, 'name' => 'a']);
    OwnedFixture::create(['user_id' => $owner->id, 'name' => 'b']);
    OwnedFixture::create(['user_id' => $other->id, 'name' => 'c']);

    expect(OwnedFixture::ownedBy($owner)->count())->toBe(2)
        ->and(OwnedFixture::ownedBy($owner->id)->pluck('name')->all())->toEqualCanonicalizing(['a', 'b'])
        ->and(OwnedFixture::ownedBy($other)->count())->toBe(1);
});
