<?php

use App\Support\SymbolTable;
use App\Support\TypeIndex;

function analysisSymbolTable(): SymbolTable
{
    $table = new SymbolTable;
    $table->addMany(extractedSymbols());

    return $table;
}

test('resolves a class-like type by its fully qualified name', function () {
    $table = analysisSymbolTable();

    expect($table->findType('App\Blog\Post')?->fullyQualifiedName)->toBe('App\Blog\Post')
        ->and($table->findType('\App\Blog\Post')?->fullyQualifiedName)->toBe('App\Blog\Post')
        ->and($table->findType('App\Blog\Missing'))->toBeNull();
});

test('lists all in-source implementers of an interface', function () {
    $implementers = analysisSymbolTable()
        ->implementorsOf('App\Blog\Publishable')
        ->map(fn ($symbol) => $symbol->fullyQualifiedName)
        ->all();

    expect($implementers)->toContain('App\Blog\Post')
        ->toContain('App\Blog\Page')
        ->toHaveCount(2);
});

test('resolves members through parents and used traits', function () {
    $table = analysisSymbolTable();

    expect($table->memberOf('App\Blog\Post', 'publish')?->fullyQualifiedName)->toBe('App\Blog\Post::publish')
        ->and($table->memberOf('App\Blog\Post', 'touch')?->fullyQualifiedName)->toBe('App\Blog\Timestamps::touch')
        ->and($table->memberOf('App\Blog\Post', 'missing'))->toBeNull();
});

test('resolves a free function by fully qualified name', function () {
    expect(analysisSymbolTable()->findFunction('App\Support\slugify')?->kind->value)->toBe('function');
});

test('the type index captures declared and phpdoc types', function () {
    $index = new TypeIndex;
    $index->addMany(extractedSymbols());

    expect($index->returnTypesOf('App\Blog\Post', 'publish'))->toBe(['bool'])
        ->and($index->parameterTypesOf('App\Blog\Post', 'slug'))->toBe(['value' => ['string']])
        ->and($index->propertyTypesOf('App\Blog\Post', 'tags'))->toContain('list')
        ->and($index->functionParameterTypesOf('App\Support\slugify'))->toBe(['value' => ['string']]);
});
