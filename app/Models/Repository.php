<?php

namespace App\Models;

use App\Concerns\BelongsToUser;
use Database\Factories\RepositoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * A GitHub-hosted PHP codebase a User has submitted for analysis. A User's set
 * of Repositories is their Repository Library.
 *
 * @property int $id
 * @property int $user_id
 * @property string $url
 * @property string $default_ref
 * @property Carbon|null $first_accessed_at
 * @property Carbon|null $last_accessed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $user
 * @property-read Collection<int, AnalysisRun> $analysisRuns
 * @property-read AnalysisRun|null $latestAnalysisRun
 */
#[Fillable(['user_id', 'url', 'default_ref', 'first_accessed_at', 'last_accessed_at'])]
class Repository extends Model
{
    use BelongsToUser;

    /** @use HasFactory<RepositoryFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'first_accessed_at' => 'datetime',
            'last_accessed_at' => 'datetime',
        ];
    }

    /**
     * The Analysis Runs performed against this Repository.
     *
     * @return HasMany<AnalysisRun, $this>
     */
    public function analysisRuns(): HasMany
    {
        return $this->hasMany(AnalysisRun::class);
    }

    /**
     * The most recent Analysis Run for this Repository.
     *
     * @return HasOne<AnalysisRun, $this>
     */
    public function latestAnalysisRun(): HasOne
    {
        return $this->hasOne(AnalysisRun::class)->latestOfMany();
    }
}
