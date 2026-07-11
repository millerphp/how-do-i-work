<?php

namespace App\Concerns;

use App\Models\User;
use App\Policies\OwnedResourcePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Owner-scoping convention for domain resources.
 *
 * Any model that "belongs to" a {@see User} (Repository, AnalysisRun, and
 * everything derived from a Run — ADR-0002) should `use` this trait. It
 * provides the owning `user()` relation and an explicit `ownedBy()` query
 * scope so callers can constrain results to a single owner without repeating
 * the `user_id` column literal.
 *
 * The model's table must have a `user_id` foreign key column.
 *
 * @mixin Model
 */
trait BelongsToUser
{
    /**
     * The User that owns this resource.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Constrain the query to resources owned by the given User.
     *
     * Accepts either a {@see User} instance or a raw user id. Pair this with
     * an owner-only policy (see {@see OwnedResourcePolicy}) so a
     * cross-owner request is denied (403) rather than silently returning an
     * empty result.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeOwnedBy(Builder $query, User|int $user): Builder
    {
        return $query->where(
            $this->qualifyColumn('user_id'),
            $user instanceof User ? $user->getKey() : $user,
        );
    }
}
