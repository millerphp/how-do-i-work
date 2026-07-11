<?php

namespace App\Support;

use App\Enums\ResolutionKind;

/**
 * The result of resolving a single call site: the callee's fully-qualified name
 * (null for `external`/`unresolved`), how it was resolved, and the call site. A
 * genuinely runtime-only call yields exactly one {@see ResolutionKind::Unresolved}
 * result carrying its site — never a fabricated callee (ADR-0001/0004).
 */
readonly class ResolvedCall
{
    public function __construct(
        public ?string $calleeFqn,
        public ResolutionKind $kind,
        public CallSite $site,
    ) {}
}
