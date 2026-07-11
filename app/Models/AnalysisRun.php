<?php

namespace App\Models;

use App\Enums\AnalysisRunStatus;
use Database\Factories\AnalysisRunFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * One pass of the pipeline over a Repository at a pinned commit. Owns the Code
 * Map (Symbols, Call Edges, Endpoints, Models), Metrics, Diagrams, and the
 * Onboarding Report produced by that pass.
 *
 * Ownership traces through the Repository — an Analysis Run has no `user_id` of
 * its own; use {@see AnalysisRun::owner()} or `$run->repository->user_id`.
 *
 * @property int $id
 * @property int $repository_id
 * @property string $ref
 * @property string|null $commit_sha
 * @property AnalysisRunStatus $status
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 * @property string|null $error
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Repository $repository
 */
#[Fillable(['repository_id', 'ref', 'commit_sha', 'status', 'started_at', 'finished_at', 'error'])]
class AnalysisRun extends Model
{
    /** @use HasFactory<AnalysisRunFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => AnalysisRunStatus::class,
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /**
     * The Repository this Run analyzed.
     *
     * @return BelongsTo<Repository, $this>
     */
    public function repository(): BelongsTo
    {
        return $this->belongsTo(Repository::class);
    }

    /**
     * The User that owns this Run, resolved through its Repository.
     */
    public function owner(): ?User
    {
        return $this->repository->user;
    }

    /**
     * The Source Files read during this Run.
     *
     * @return HasMany<SourceFile, $this>
     */
    public function sourceFiles(): HasMany
    {
        return $this->hasMany(SourceFile::class);
    }

    /**
     * The Symbols extracted during this Run.
     *
     * @return HasMany<Symbol, $this>
     */
    public function symbols(): HasMany
    {
        return $this->hasMany(Symbol::class);
    }

    /**
     * The Call Edges resolved during this Run (the Call Graph).
     *
     * @return HasMany<CallEdge, $this>
     */
    public function callEdges(): HasMany
    {
        return $this->hasMany(CallEdge::class);
    }

    /**
     * The Endpoints exposed by the Repository as of this Run.
     *
     * @return HasMany<Endpoint, $this>
     */
    public function endpoints(): HasMany
    {
        return $this->hasMany(Endpoint::class);
    }

    /**
     * The data Models discovered during this Run.
     *
     * @return HasMany<AnalyzedModel, $this>
     */
    public function analyzedModels(): HasMany
    {
        return $this->hasMany(AnalyzedModel::class);
    }

    /**
     * The summary Metrics computed over this Run's Code Map.
     *
     * @return HasMany<Metric, $this>
     */
    public function metrics(): HasMany
    {
        return $this->hasMany(Metric::class);
    }

    /**
     * The Diagrams rendered from this Run's Code Map.
     *
     * @return HasMany<Diagram, $this>
     */
    public function diagrams(): HasMany
    {
        return $this->hasMany(Diagram::class);
    }

    /**
     * The Onboarding Report compiled from this Run.
     *
     * @return HasOne<OnboardingReport, $this>
     */
    public function onboardingReport(): HasOne
    {
        return $this->hasOne(OnboardingReport::class);
    }
}
