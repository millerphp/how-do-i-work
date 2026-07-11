<?php

namespace App\Http\Controllers;

use App\Models\AnalysisRun;
use App\Policies\AnalysisRunPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RunReportController extends Controller
{
    /**
     * Download the Run's Onboarding Report as a `.md` file.
     *
     * Owner-scoped (ADR-0002): a non-owner is rejected with 403 by the
     * {@see AnalysisRunPolicy}. A Run with no compiled report yet
     * (still processing, or failed) 404s rather than serving an empty file.
     */
    public function show(AnalysisRun $run): StreamedResponse
    {
        Gate::authorize('view', $run);

        $report = $run->onboardingReport;

        abort_if($report === null, 404);

        $filename = 'onboarding-report-'.Str::slug((string) ($run->commit_sha ?? $run->getKey())).'.md';

        return response()->streamDownload(
            function () use ($report): void {
                echo $report->markdown;
            },
            $filename,
            [
                'Content-Type' => 'text/markdown; charset=UTF-8',
            ],
        );
    }
}
