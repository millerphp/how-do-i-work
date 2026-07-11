<?php

use App\Models\AnalysisRun;
use App\Models\AnalyzedModel;

/**
 * The extracted Model for a class FQN in the Laravel fixture repo (null when the
 * class was not detected as a Model).
 */
function laravelModel(AnalysisRun $run, string $classFqn): ?AnalyzedModel
{
    $symbol = $run->symbols()->where('fully_qualified_name', $classFqn)->sole();

    return $run->analyzedModels()->where('symbol_id', $symbol->id)->first();
}

test('an eloquent model surfaces attribute names from fillable, casts, and @property', function () {
    [$run] = extractLaravelRepo();

    $post = laravelModel($run, 'App\Models\Post');

    expect($post)->not->toBeNull()
        ->and($post->attributes)->toContain('title')->toContain('body')       // $fillable
        ->and($post->attributes)->toContain('published_at')->toContain('is_featured') // casts()
        ->and($post->attributes)->toContain('id')->toContain('slug');         // @property
});

test('relationship methods yield relationships with the correct type and target model', function () {
    [$run] = extractLaravelRepo();

    $relationships = collect(laravelModel($run, 'App\Models\Post')->relationships)->keyBy('name');

    expect($relationships['comments']['type'])->toBe('hasMany')
        ->and($relationships['comments']['related'])->toBe('App\Models\Comment')
        ->and($relationships['author']['type'])->toBe('belongsTo')
        ->and($relationships['author']['related'])->toBe('App\Models\User');
});

test('a model that extends an in-source abstract base is detected via the chain', function () {
    [$run] = extractLaravelRepo();

    // Post extends BaseModel (abstract) extends Illuminate\...\Model.
    expect(laravelModel($run, 'App\Models\Post'))->not->toBeNull()
        ->and(laravelModel($run, 'App\Models\Comment'))->not->toBeNull();
});

test('a non-model class and an abstract base model are not misdetected as models', function () {
    [$run] = extractLaravelRepo();

    expect(laravelModel($run, 'App\Services\PostService'))->toBeNull()
        ->and(laravelModel($run, 'App\Models\BaseModel'))->toBeNull();
});
