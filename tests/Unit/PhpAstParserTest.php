<?php

use App\Services\NikicPhpAstParser;

test('parses valid php into an ast with no gaps', function () {
    $parsed = (new NikicPhpAstParser)->parse('<?php namespace Demo; class Foo {}', 'Foo.php');

    expect($parsed->path)->toBe('Foo.php')
        ->and($parsed->ast)->not->toBeEmpty()
        ->and($parsed->gaps)->toBeEmpty()
        ->and($parsed->isParseable())->toBeTrue();
});

test('records a parse gap for unparseable source without throwing', function () {
    $parsed = (new NikicPhpAstParser)->parse("<?php class Broken { function x() { return 'oops", 'Broken.php');

    expect($parsed->gaps)->not->toBeEmpty()
        ->and($parsed->isParseable())->toBeFalse()
        ->and($parsed->gaps[0]->path)->toBe('Broken.php')
        ->and($parsed->gaps[0]->message)->not->toBeEmpty();
});
