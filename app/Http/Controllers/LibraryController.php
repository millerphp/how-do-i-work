<?php

namespace App\Http\Controllers;

use App\Models\Repository;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LibraryController extends Controller
{
    /**
     * Show the authenticated User's Repository Library, most-recently-accessed
     * first, each with a summary of its latest Analysis Run.
     */
    public function index(Request $request): Response
    {
        $repositories = Repository::query()
            ->ownedBy($request->user())
            ->with('latestAnalysisRun')
            ->orderByDesc('last_accessed_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Repository $repository): array => [
                'id' => $repository->id,
                'url' => $repository->url,
                'name' => $this->deriveName($repository->url),
                'defaultRef' => $repository->default_ref,
                'lastAccessedAt' => $repository->last_accessed_at?->toIso8601String(),
                'latestRun' => $repository->latestAnalysisRun === null ? null : [
                    'id' => $repository->latestAnalysisRun->id,
                    'ref' => $repository->latestAnalysisRun->ref,
                    'status' => $repository->latestAnalysisRun->status->value,
                    'finishedAt' => $repository->latestAnalysisRun->finished_at?->toIso8601String(),
                    'error' => $repository->latestAnalysisRun->error,
                ],
            ])
            ->all();

        return Inertia::render('Library', [
            'repositories' => $repositories,
        ]);
    }

    /**
     * Derive a display name ("owner/repo") from a GitHub URL.
     */
    protected function deriveName(string $url): string
    {
        return trim((string) parse_url($url, PHP_URL_PATH), '/') ?: $url;
    }
}
