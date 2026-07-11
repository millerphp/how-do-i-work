<?php

namespace App\Http\Controllers;

use App\Enums\AnalysisRunStatus;
use App\Http\Requests\StoreRepositoryRequest;
use App\Jobs\ProcessAnalysisRun;
use App\Models\Repository;
use App\Policies\RepositoryPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;

class RepositoryController extends Controller
{
    /**
     * Ingest a submitted GitHub URL: upsert the Repository for the User, queue a
     * new Analysis Run, and dispatch the background job (ADR-0006).
     */
    public function store(StoreRepositoryRequest $request): RedirectResponse
    {
        $user = $request->user();
        $url = $this->normalizeUrl($request->string('url')->toString());
        $ref = $request->filled('ref') ? $request->string('ref')->toString() : null;

        $repository = Repository::firstOrNew([
            'user_id' => $user->id,
            'url' => $url,
        ]);

        $attributes = ['last_accessed_at' => now()];

        if (! $repository->exists) {
            $attributes['first_accessed_at'] = now();
            $attributes['default_ref'] = $ref ?? 'main';
        } elseif ($ref !== null) {
            $attributes['default_ref'] = $ref;
        }

        $repository->fill($attributes)->save();

        $run = $repository->analysisRuns()->create([
            'ref' => $ref ?? $repository->default_ref,
            'status' => AnalysisRunStatus::Queued,
        ]);

        ProcessAnalysisRun::dispatch($run, $user->id);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Analysis queued for :name.', ['name' => $this->deriveName($url)]),
        ]);

        return to_route('runs.show', $run);
    }

    /**
     * Rerun the pipeline for an existing Repository: queue a fresh Analysis Run
     * and dispatch the background job (run-comparison.md). Prior Runs are
     * preserved so the two can be compared. Owner-scoped (ADR-0002): a non-owner
     * is rejected with 403 by the {@see RepositoryPolicy}.
     */
    public function rerun(Repository $repository): RedirectResponse
    {
        Gate::authorize('update', $repository);

        $repository->forceFill(['last_accessed_at' => now()])->save();

        $run = $repository->analysisRuns()->create([
            'ref' => $repository->default_ref,
            'status' => AnalysisRunStatus::Queued,
        ]);

        ProcessAnalysisRun::dispatch($run, $repository->user_id);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Rerun queued for :name.', ['name' => $this->deriveName($repository->url)]),
        ]);

        return to_route('runs.show', $run);
    }

    /**
     * Canonicalize a GitHub URL so resubmissions match the stored Repository.
     */
    protected function normalizeUrl(string $url): string
    {
        $url = trim($url);
        $url = preg_replace('#/+$#', '', $url) ?? $url;

        return Str::of($url)->replaceEnd('.git', '')->toString();
    }

    /**
     * Derive a display name ("owner/repo") from a GitHub URL.
     */
    protected function deriveName(string $url): string
    {
        return trim((string) parse_url($url, PHP_URL_PATH), '/') ?: $url;
    }
}
