<?php

namespace App\Policies;

/**
 * Owner-only authorization for Repositories.
 *
 * A Repository carries `user_id` directly, so the shared owner-only rules in
 * {@see OwnedResourcePolicy} apply verbatim — no body is needed. Auto-discovery
 * maps `App\Models\Repository` to this class.
 */
class RepositoryPolicy extends OwnedResourcePolicy {}
