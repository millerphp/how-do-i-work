<?php

namespace App\Models;

use Database\Factories\OnboardingReportFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The downloadable Markdown briefing compiled from an Analysis Run.
 *
 * @property int $id
 * @property int $analysis_run_id
 * @property string $markdown
 * @property Carbon|null $generated_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read AnalysisRun $analysisRun
 */
#[Fillable(['analysis_run_id', 'markdown', 'generated_at'])]
class OnboardingReport extends Model
{
    /** @use HasFactory<OnboardingReportFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'generated_at' => 'datetime',
        ];
    }

    /**
     * The Analysis Run this Report was compiled from.
     *
     * @return BelongsTo<AnalysisRun, $this>
     */
    public function analysisRun(): BelongsTo
    {
        return $this->belongsTo(AnalysisRun::class);
    }
}
