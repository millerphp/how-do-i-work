<?php

namespace App\Policies;

use App\Models\AnalysisRun;
use App\Models\User;

/**
 * Owner-only authorization for Analysis Runs.
 *
 * An Analysis Run has no `user_id` of its own; ownership resolves through its
 * Repository (ADR-0002). Every entity derived from a Run (Source Files, Symbols,
 * Call Edges, Endpoints, Models, Metrics, Diagrams, the Onboarding Report) is
 * only ever reached through an owned Run, so those deeper entities need no
 * individual policy in M2 — guarding the Run guards its whole Code Map.
 */
class AnalysisRunPolicy
{
    /**
     * Any authenticated User may list Runs (their query is owner-scoped).
     */
    public function viewAny(User $user): bool
    {
        return true;
    }

    /**
     * Only the owner of the Run's Repository may view it.
     */
    public function view(User $user, AnalysisRun $run): bool
    {
        return $this->ownedBy($user, $run);
    }

    /**
     * Only the owner of the Run's Repository may update it.
     */
    public function update(User $user, AnalysisRun $run): bool
    {
        return $this->ownedBy($user, $run);
    }

    /**
     * Only the owner of the Run's Repository may delete it.
     */
    public function delete(User $user, AnalysisRun $run): bool
    {
        return $this->ownedBy($user, $run);
    }

    /**
     * Determine whether the Run is owned by the given User, via its Repository.
     */
    protected function ownedBy(User $user, AnalysisRun $run): bool
    {
        return (int) $run->repository->user_id === $user->getKey();
    }
}
