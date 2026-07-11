<?php

use App\Enums\SymbolKind;
use App\Enums\Visibility;

test('extracts a class with its namespace, fqn, and inheritance relationships', function () {
    $post = extractedSymbols()->get('App\Blog\Post');

    expect($post)->not->toBeNull()
        ->and($post->kind)->toBe(SymbolKind::ClassKind)
        ->and($post->name)->toBe('Post')
        ->and($post->namespace)->toBe('App\Blog')
        ->and($post->fullyQualifiedName)->toBe('App\Blog\Post')
        ->and($post->visibility)->toBeNull()
        ->and($post->extends)->toBe('App\Models\Model')
        ->and($post->implements)->toBe(['App\Blog\Publishable'])
        ->and($post->usesTraits)->toBe(['App\Blog\Timestamps']);
});

test('extracts interface, trait, and enum type kinds', function () {
    $symbols = extractedSymbols();

    expect($symbols->get('App\Blog\Publishable')->kind)->toBe(SymbolKind::Interface)
        ->and($symbols->get('App\Blog\Timestamps')->kind)->toBe(SymbolKind::Trait)
        ->and($symbols->get('App\Blog\Status')->kind)->toBe(SymbolKind::Enum);
});

test('extracts methods with visibility and their owning type', function () {
    $symbols = extractedSymbols();

    $publish = $symbols->get('App\Blog\Post::publish');
    $slug = $symbols->get('App\Blog\Post::slug');
    $secret = $symbols->get('App\Blog\Post::secret');

    expect($publish->kind)->toBe(SymbolKind::Method)
        ->and($publish->visibility)->toBe(Visibility::Public)
        ->and($publish->parentFqn)->toBe('App\Blog\Post')
        ->and($slug->visibility)->toBe(Visibility::Protected)
        ->and($secret->visibility)->toBe(Visibility::Private);
});

test('extracts declared and promoted properties with visibility', function () {
    $symbols = extractedSymbols();

    expect($symbols->get('App\Blog\Post::$title')->visibility)->toBe(Visibility::Public)
        ->and($symbols->get('App\Blog\Post::$title')->kind)->toBe(SymbolKind::Property)
        ->and($symbols->get('App\Blog\Post::$views')->visibility)->toBe(Visibility::Protected)
        ->and($symbols->get('App\Blog\Post::$tags')->visibility)->toBe(Visibility::Private)
        ->and($symbols->get('App\Blog\Post::$author')->visibility)->toBe(Visibility::Private)
        ->and($symbols->get('App\Blog\Post::$author')->parentFqn)->toBe('App\Blog\Post');
});

test('extracts a free function with no owner', function () {
    $slugify = extractedSymbols()->get('App\Support\slugify');

    expect($slugify->kind)->toBe(SymbolKind::Function)
        ->and($slugify->namespace)->toBe('App\Support')
        ->and($slugify->parentFqn)->toBeNull()
        ->and($slugify->visibility)->toBeNull();
});
