<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

The Laravel Boost guidelines are specifically curated by Laravel maintainers for this application. These guidelines should be followed closely to ensure the best experience when building Laravel applications.

## Foundational Context

This application is a Laravel application and its main Laravel ecosystems package & versions are below. You are an expert with them all. Ensure you abide by these specific packages & versions.

- php - 8.5
- inertiajs/inertia-laravel (INERTIA_LARAVEL) - v3
- laravel/fortify (FORTIFY) - v1
- laravel/framework (LARAVEL) - v13
- laravel/prompts (PROMPTS) - v0
- laravel/wayfinder (WAYFINDER) - v0
- larastan/larastan (LARASTAN) - v3
- laravel/boost (BOOST) - v2
- laravel/mcp (MCP) - v0
- laravel/pail (PAIL) - v1
- laravel/pint (PINT) - v1
- laravel/sail (SAIL) - v1
- pestphp/pest (PEST) - v4
- phpunit/phpunit (PHPUNIT) - v12
- @inertiajs/vue3 (INERTIA_VUE) - v3
- tailwindcss (TAILWINDCSS) - v4
- vue (VUE) - v3
- @laravel/vite-plugin-wayfinder (WAYFINDER_VITE) - v0
- eslint (ESLINT) - v9
- prettier (PRETTIER) - v3

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain—don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If the user doesn't see a frontend change reflected in the UI, it could mean they need to run `npm run build`, `npm run dev`, or `composer run dev`. Ask them.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

## Replies

- Be concise in your explanations - focus on what's important rather than explaining obvious details.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Always use `search-docs` before making code changes. Do not skip this step. It returns version-specific docs based on installed packages automatically.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.

=== tests rules ===

# Test Enforcement

- Every change must be programmatically tested. Write a new test or update an existing test, then run the affected tests to make sure they pass.
- Run the minimum number of tests needed to ensure code quality and speed. Use `php artisan test --compact` with a specific filename or filter.

=== inertia-laravel/core rules ===

# Inertia

- Inertia creates fully client-side rendered SPAs without modern SPA complexity, leveraging existing server-side patterns.
- Components live in `resources/js/pages` (unless specified in `vite.config.js`). Use `Inertia::render()` for server-side routing instead of Blade views.
- ALWAYS use `search-docs` tool for version-specific Inertia documentation and updated code examples.
- IMPORTANT: Activate `inertia-vue-development` when working with Inertia Vue client-side patterns.

# Inertia v3

- Use all Inertia features from v1, v2, and v3. Check the documentation before making changes to ensure the correct approach.
- New v3 features: standalone HTTP requests (`useHttp` hook), optimistic updates with automatic rollback, layout props (`useLayoutProps` hook), instant visits, simplified SSR via `@inertiajs/vite` plugin, custom exception handling for error pages.
- Carried over from v2: deferred props, infinite scroll, merging props, polling, prefetching, once props, flash data.
- When using deferred props, add an empty state with a pulsing or animated skeleton.
- Axios has been removed. Use the built-in XHR client with interceptors, or install Axios separately if needed.
- `Inertia::lazy()` / `LazyProp` has been removed. Use `Inertia::optional()` instead.
- Prop types (`Inertia::optional()`, `Inertia::defer()`, `Inertia::merge()`) work inside nested arrays with dot-notation paths.
- SSR works automatically in Vite dev mode with `@inertiajs/vite` - no separate Node.js server needed during development.
- Event renames: `invalid` is now `httpException`, `exception` is now `networkError`.
- `router.cancel()` replaced by `router.cancelAll()`.
- The `future` configuration namespace has been removed - all v2 future options are now always enabled.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

## Vite Error

- If you receive an "Illuminate\Foundation\ViteException: Unable to locate file in Vite manifest" error, you can run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

=== wayfinder/core rules ===

# Laravel Wayfinder

Use Wayfinder to generate TypeScript functions for Laravel routes. Import from `@/actions/` (controllers) or `@/routes/` (named routes).

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== pest/core rules ===

## Pest

- This project uses Pest for testing. Create tests: `php artisan make:test --pest {name}`.
- The `{name}` argument should not include the test suite directory. Use `php artisan make:test --pest SomeFeatureTest` instead of `php artisan make:test --pest Feature/SomeFeatureTest`.
- Run tests: `php artisan test --compact` or filter: `php artisan test --compact --filter=testName`.
- Do NOT delete tests without approval.

=== inertia-vue/core rules ===

# Inertia + Vue

Vue components must have a single root element.
- IMPORTANT: Activate `inertia-vue-development` when working with Inertia Vue client-side patterns.

</laravel-boost-guidelines>

<!-- The section below is maintained by hand. Laravel Boost only regenerates the
     <laravel-boost-guidelines> block above it, so anything here survives `boost update`. -->

# how do i work

**how do i work** is an onboarding sidekick for PHP codebases. Point it at a GitHub
PHP repository and it reads the source — **statically, without ever executing it** —
to extract a useful map of the project, then presents that map as browsable data,
diagrams, and a downloadable Markdown briefing that helps a new engineer get oriented
fast.

The pipeline, end to end:

1. **Ingest** — accept a GitHub PHP repository (URL + ref/commit) and fetch its source.
2. **Read** — parse the PHP source into an AST. We *read* the code; we never run it.
3. **Map** — extract structure and relationships: classes / interfaces / traits /
   enums, methods and functions, what-calls-what (call graph), HTTP endpoints/routes,
   data models, and summary metrics (counts, sizes).
4. **Diagram** — render the map as diagrams (class relationships, call graphs, model
   relationships, route maps).
5. **Export** — compile a downloadable Markdown onboarding report from the analysis.

This app itself is a Laravel + Inertia + Vue application (see the Laravel Boost stack
rules above). It is **spec-first**: the product is defined in `/spec` before it is
built. There is no application feature code yet — we are writing the specs first.

# Spec-Driven Development

> Code is a build artifact of the specification — not the source of truth.
> All code generation, review, and refactoring must be grounded in the specs
> referenced here.

## Spec Hierarchy

All specifications live in `/spec`. Code must not diverge from these documents.
If the code and a spec conflict, the spec wins — update the code, not the spec,
unless a spec change is explicitly intended and documented.

```
/spec
  /domain            # Core domain model — Repository, Analysis Run, Symbol, Endpoint, etc.
  /features          # Per-feature specs (ingestion, analysis, diagrams, report export…)
  /decisions         # Architecture Decision Records (ADRs, NNNN-short-title.md)
  /interfaces        # API contracts, request/response shapes, report/diagram formats
  GLOSSARY.md        # Canonical terminology — use these terms verbatim
  OPEN-QUESTIONS.md  # Tracker for unknowns needing confirmation, with safe defaults
```

**Before writing code for a feature:** read the governing spec in full, plus any
interfaces it touches, the domain model if new entities are involved, and any ADRs
that constrain it.

> **Two sources of truth.** `/spec` is the **behavioral** source of truth (*what* to
> build); **`BUILD.md`** (repo root) is the **execution** source of truth (*order* +
> the definition of done). When they disagree, the spec wins on behavior; `BUILD.md`
> wins on sequencing and the done-bar. Work milestone by milestone and tick its
> checkboxes only when the Definition of Done holds.

## What a Bug Means Here

> A bug is a gap between the specification and the implementation — not bad code.

Before writing a fix:

1. Identify which spec document governs the affected behavior.
2. Determine whether the spec is ambiguous or the implementation diverged.
3. If the spec is ambiguous — update the spec first, then implement.
4. If the implementation diverged — correct the implementation to match the spec.
5. Never patch code to pass a test if the spec does not support the behavior.

## Engineering Principles

Follow **SOLID** strictly. When generating or reviewing code, apply in priority order:

1. **Single Responsibility** — one reason to change per class/module/method. If you
   need "and" to describe it, split it.
2. **Open/Closed** — extend through abstraction, not modification. Prefer
   interfaces/contracts over concrete inheritance.
3. **Liskov Substitution** — subtypes must be substitutable without altering
   correctness. Flag any violation explicitly.
4. **Interface Segregation** — narrow, focused interfaces; no client depends on
   methods it does not use.
5. **Dependency Inversion** — depend on abstractions; inject dependencies (use the
   Laravel service container), do not instantiate them internally.

Non-negotiable:

- No magic numbers or strings — name and document all constants (config/enums).
- Public interfaces are documented (PHPDoc) before implementation.
- Error states are explicit — no silent failures.
- Side effects are isolated and clearly identified.

## Code Generation Rules

When generating code from a spec:

- Read the relevant spec file in full before writing any code.
- Use terminology from `GLOSSARY.md` exactly — do not invent synonyms.
- Implement what the spec states, nothing more.
- If the spec has a gap requiring a judgment call, pause and state the assumption
  explicitly before proceeding — do not silently fill gaps.
- Generate interfaces and contracts before implementations.
- If an implementation decision conflicts with a SOLID principle, flag it rather
  than silently compromising.

## Architectural Decisions (ADRs)

Significant decisions are recorded as ADRs in `/spec/decisions/`, named
`NNN-short-title.md`. Each captures:

- **Status:** Proposed / Accepted / Superseded
- **Context:** why the decision was needed
- **Decision:** what was decided
- **Consequences:** what it enables and constrains
- **Supersedes / Superseded by:** links to related ADRs

ADRs are append-only. Never edit an accepted ADR — write a new one that supersedes it.

## Glossary Discipline

`/spec/GLOSSARY.md` is the canonical source for all domain terminology.

- If a term appears in code that is not in the glossary, add it before the PR merges.
- If a term in code differs from the glossary, the code is wrong.
- Use glossary terms verbatim in code, comments, and variable names.

## Pull Request Expectations

Every PR that modifies source code must also:

- [ ] Update the relevant `/spec/features/` document if behavior changed.
- [ ] Add or update an ADR in `/spec/decisions/` if an architectural decision was made.
- [ ] Update `/spec/GLOSSARY.md` if new terms were introduced.
- [ ] Resolve or update any related item in `/spec/OPEN-QUESTIONS.md`.
- [ ] Add or update Pest tests for the code it introduces, and run them
      (`php artisan test --compact`).
- [ ] Run `vendor/bin/pint --dirty --format agent` so formatting matches project style.
- [ ] Pass spec-alignment review.

PRs that modify spec files without corresponding code changes are valid — spec
refinement is legitimate work.

## Context for AI Sessions

When starting a new coding session, ground Claude in:

1. The feature spec from `/spec/features/` for what's being built.
2. Any interfaces from `/spec/interfaces/` the feature touches.
3. The domain model if new entities are involved.
4. Any relevant ADRs that constrain the implementation.
5. Any related entries in `/spec/OPEN-QUESTIONS.md` (and their safe defaults).

Do not paste existing implementation code as context unless debugging a specific
divergence — the spec is the source of truth, not the existing code.

## Out of Scope

Do not generate the following without explicit instruction and a corresponding
spec update:

- New public interfaces or API surface
- New dependencies or third-party integrations
- Database schema changes
- Changes to error-handling contracts
- Performance optimizations that change observable behavior
