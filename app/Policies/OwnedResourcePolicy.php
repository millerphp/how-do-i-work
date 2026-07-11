<?php

namespace App\Policies;

use App\Concerns\BelongsToUser;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Owner-only authorization base for domain resources.
 *
 * Every Repository, AnalysisRun, and Run-derived resource is owned by a single
 * User and may only be viewed or acted upon by that owner (ADR-0002). Concrete
 * M2 policies extend this class and — because they only enforce ownership —
 * usually need no body at all:
 *
 * ```php
 * namespace App\Policies;
 *
 * class RepositoryPolicy extends OwnedResourcePolicy {}
 * ```
 *
 * Laravel's policy auto-discovery maps `App\Models\Repository` to
 * `App\Policies\RepositoryPolicy`, so no explicit `Gate::policy()` registration
 * is required (this app registers none). Controllers guard actions with
 * `Gate::authorize('view', $repository)` (or `$this->authorize(...)`), which
 * returns a 403 for a non-owner. Pair with the {@see BelongsToUser}
 * `ownedBy()` scope so list queries are constrained to the owner as well.
 *
 * The resource model must expose a `user_id` attribute identifying its owner.
 */
abstract class OwnedResourcePolicy
{
    /**
     * Any authenticated User may list resources (their query is owner-scoped).
     */
    public function viewAny(User $user): bool
    {
        return true;
    }

    /**
     * Only the owner may view the resource.
     */
    public function view(User $user, Model $resource): bool
    {
        return $this->ownedBy($user, $resource);
    }

    /**
     * Any authenticated User may create a resource (owned by themselves).
     */
    public function create(User $user): bool
    {
        return true;
    }

    /**
     * Only the owner may update the resource.
     */
    public function update(User $user, Model $resource): bool
    {
        return $this->ownedBy($user, $resource);
    }

    /**
     * Only the owner may delete the resource.
     */
    public function delete(User $user, Model $resource): bool
    {
        return $this->ownedBy($user, $resource);
    }

    /**
     * Determine whether the resource is owned by the given User.
     */
    protected function ownedBy(User $user, Model $resource): bool
    {
        $ownerId = $resource->getAttribute('user_id');

        return $ownerId !== null && (int) $ownerId === $user->getKey();
    }
}
