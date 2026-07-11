<?php

use App\Enums\ResolutionKind;

test('A::run() calling B::help() resolves to one direct edge', function () {
    $calls = resolveCallsFor('App\Graph\A::run');

    expect($calls)->toHaveCount(1)
        ->and($calls[0]->kind)->toBe(ResolutionKind::Direct)
        ->and($calls[0]->calleeFqn)->toBe('App\Graph\B::help');
});

test('a constructor-injected typed property resolves to one inferred edge', function () {
    $calls = resolveCallsFor('App\Graph\Consumer::handle');

    expect($calls)->toHaveCount(1)
        ->and($calls[0]->kind)->toBe(ResolutionKind::Inferred)
        ->and($calls[0]->calleeFqn)->toBe('App\Graph\Service::do');
});

test('an interface receiver fans out to one polymorphic edge per in-source implementer', function () {
    $calls = resolveCallsFor('App\Graph\Dispatcher::fire');
    $callees = collect($calls)->pluck('calleeFqn')->all();

    expect($calls)->toHaveCount(2)
        ->and(collect($calls)->every(fn ($call) => $call->kind === ResolutionKind::Polymorphic))->toBeTrue()
        ->and($callees)->toContain('App\Graph\SmsNotifier::notify')
        ->and($callees)->toContain('App\Graph\EmailNotifier::notify');
});

test('a variable method name resolves to one unresolved entry recording the call site', function () {
    $calls = resolveCallsFor('App\Graph\Dynamic::call');

    expect($calls)->toHaveCount(1)
        ->and($calls[0]->kind)->toBe(ResolutionKind::Unresolved)
        ->and($calls[0]->calleeFqn)->toBeNull()
        ->and($calls[0]->site->line)->toBeGreaterThan(0)
        ->and($calls[0]->site->callerFqn)->toBe('App\Graph\Dynamic::call');
});

test('a call into a vendor class not in source is external', function () {
    $calls = resolveCallsFor('App\Graph\Caller::ping');

    expect($calls)->toHaveCount(1)
        ->and($calls[0]->kind)->toBe(ResolutionKind::External)
        ->and($calls[0]->calleeFqn)->toBeNull();
});

test('a self-recursive method resolves to a self-edge', function () {
    $calls = resolveCallsFor('App\Graph\Recursive::loop');

    expect($calls)->toHaveCount(1)
        ->and($calls[0]->kind)->toBe(ResolutionKind::Direct)
        ->and($calls[0]->calleeFqn)->toBe('App\Graph\Recursive::loop');
});

test('an inline new receiver is direct while an assigned variable is inferred', function () {
    expect(resolveCallsFor('App\Graph\Renderer::draw')[0]->kind)->toBe(ResolutionKind::Direct);

    $assemble = resolveCallsFor('App\Graph\Assembler::assemble');

    expect($assemble)->toHaveCount(1)
        ->and($assemble[0]->kind)->toBe(ResolutionKind::Inferred)
        ->and($assemble[0]->calleeFqn)->toBe('App\Graph\Widget::render');
});

test('free-function calls resolve direct in source and external for builtins', function () {
    $byKind = collect(resolveCallsFor('App\Graph\usesHelper'))->keyBy(fn ($call) => $call->kind->value);

    expect($byKind)->toHaveCount(2)
        ->and($byKind[ResolutionKind::Direct->value]->calleeFqn)->toBe('App\Graph\helper')
        ->and($byKind->has(ResolutionKind::External->value))->toBeTrue()
        ->and($byKind[ResolutionKind::External->value]->calleeFqn)->toBeNull();
});
