<?php

namespace App\Services;

use App\Contracts\EndpointExtractor;
use App\Enums\Framework;
use App\Models\Endpoint;
use App\Support\ExtractionContext;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Expression;

/**
 * Reads Laravel route definitions statically (ADR-0001/0007) from the retained
 * `routes/*.php` ASTs: top-level `Route::get/post/...` calls, `resource` /
 * `apiResource` registrations, and `group`/`prefix`/`middleware`/`controller`
 * chains — composing each Endpoint's final URI and middleware from its inherited
 * group context. Handlers link to their controller-action Symbol where in source;
 * closures produce an Endpoint with no handler.
 *
 * Only statically visible routes are seen — routes built from config/DB or in
 * loops are invisible by design and noted elsewhere as a Known Gap.
 */
class LaravelEndpointExtractor implements EndpointExtractor
{
    /** HTTP verb methods on the Route facade => the persisted method string. */
    private const VERBS = [
        'get' => 'GET',
        'post' => 'POST',
        'put' => 'PUT',
        'patch' => 'PATCH',
        'delete' => 'DELETE',
        'options' => 'OPTIONS',
        'head' => 'HEAD',
    ];

    /** Resource controller actions => [http method, URI suffix, whether it is API-safe]. */
    private const RESOURCE_ACTIONS = [
        'index' => ['GET', '', true],
        'create' => ['GET', '/create', false],
        'store' => ['POST', '', true],
        'show' => ['GET', '/{param}', true],
        'edit' => ['GET', '/{param}/edit', false],
        'update' => ['PUT', '/{param}', true],
        'destroy' => ['DELETE', '/{param}', true],
    ];

    public function framework(): Framework
    {
        return Framework::Laravel;
    }

    /**
     * @return list<Endpoint>
     */
    public function extract(ExtractionContext $context): array
    {
        /** @var list<Endpoint> $endpoints */
        $endpoints = [];

        foreach ($context->routeFiles as $file) {
            $this->walk($file->ast, [], [], null, $context, $endpoints);
        }

        return $endpoints;
    }

    /**
     * Walk a list of statements, handling each Route registration in the current
     * group context (accumulated URI prefixes, middleware, and default controller).
     *
     * @param  list<Node>  $statements
     * @param  list<string>  $prefixes
     * @param  list<string>  $middleware
     * @param  list<Endpoint>  $endpoints
     */
    private function walk(array $statements, array $prefixes, array $middleware, ?string $controller, ExtractionContext $context, array &$endpoints): void
    {
        foreach ($statements as $statement) {
            if (! $statement instanceof Expression) {
                continue;
            }

            $expr = $statement->expr;

            if (! $expr instanceof StaticCall && ! $expr instanceof MethodCall) {
                continue;
            }

            /** @var list<array{name: ?string, args: array<Arg>}> $chain */
            $chain = [];

            if ($this->unwind($expr, $chain) === null) {
                continue;
            }

            $this->handleChain($chain, $prefixes, $middleware, $controller, $context, $endpoints);
        }
    }

    /**
     * Flatten a fluent `Route::x(...)->y(...)` chain into an ordered list of calls
     * (root first). Returns the rooting `Route::` static call, or null when the
     * chain does not root at the Route facade.
     *
     * @param  list<array{name: ?string, args: array<Arg>}>  $chain
     */
    private function unwind(Expr $expr, array &$chain): ?StaticCall
    {
        if ($expr instanceof StaticCall) {
            if (! $this->isRouteFacade($expr->class)) {
                return null;
            }

            array_unshift($chain, ['name' => $this->identifier($expr->name), 'args' => $expr->getArgs()]);

            return $expr;
        }

        if ($expr instanceof MethodCall) {
            $root = $this->unwind($expr->var, $chain);

            if ($root === null) {
                return null;
            }

            $chain[] = ['name' => $this->identifier($expr->name), 'args' => $expr->getArgs()];

            return $root;
        }

        return null;
    }

    /**
     * Interpret a flattened chain: gather inherited modifiers, then either recurse
     * into a group closure or emit endpoint(s).
     *
     * @param  list<array{name: ?string, args: array<Arg>}>  $chain
     * @param  list<string>  $prefixes
     * @param  list<string>  $middleware
     * @param  list<Endpoint>  $endpoints
     */
    private function handleChain(array $chain, array $prefixes, array $middleware, ?string $controller, ExtractionContext $context, array &$endpoints): void
    {
        /** @var array{name: ?string, args: array<Arg>}|null $verb */
        $verb = null;
        /** @var array{name: string, args: array<Arg>}|null $resource */
        $resource = null;
        /** @var array{name: string, args: array<Arg>}|null $group */
        $group = null;
        /** @var list<string> $only */
        $only = [];
        /** @var list<string> $except */
        $except = [];

        foreach ($chain as $call) {
            $name = $call['name'];

            if ($name === null) {
                continue;
            }

            if ($name === 'prefix') {
                $prefix = $this->stringArg($call['args'], 0);

                if ($prefix !== null) {
                    $prefixes[] = $prefix;
                }
            } elseif ($name === 'middleware') {
                foreach ($this->stringListArg($call['args'], 0) as $mw) {
                    $middleware[] = $mw;
                }
            } elseif ($name === 'controller') {
                $controller = $this->classArg($call['args'], 0) ?? $controller;
            } elseif ($name === 'group') {
                $group = $call;
            } elseif ($name === 'only') {
                $only = $this->stringListArg($call['args'], 0);
            } elseif ($name === 'except') {
                $except = $this->stringListArg($call['args'], 0);
            } elseif ($name === 'resource' || $name === 'apiResource') {
                $resource = $call;
            } elseif (isset(self::VERBS[$name]) || $name === 'any' || $name === 'match') {
                $verb = $call;
            }
        }

        if ($group !== null) {
            [$prefixes, $middleware] = $this->applyGroupConfig($group['args'], $prefixes, $middleware);
            $closure = $this->groupClosure($group['args']);

            if ($closure !== null) {
                $this->walk($closure, $prefixes, $middleware, $controller, $context, $endpoints);
            }

            return;
        }

        if ($resource !== null) {
            $this->emitResource($resource, $prefixes, $middleware, $only, $except, $context, $endpoints);

            return;
        }

        if ($verb !== null) {
            $this->emitVerb($verb, $prefixes, $middleware, $controller, $context, $endpoints);
        }
    }

    /**
     * Fold the array-config form `Route::group(['prefix' => .., 'middleware' => ..], fn)`
     * into the current prefixes/middleware.
     *
     * @param  array<Arg>  $args
     * @param  list<string>  $prefixes
     * @param  list<string>  $middleware
     * @return array{0: list<string>, 1: list<string>}
     */
    private function applyGroupConfig(array $args, array $prefixes, array $middleware): array
    {
        $config = $args[0]->value ?? null;

        if ($config instanceof Array_) {
            foreach ($config->items as $item) {
                $key = $item->key instanceof String_ ? $item->key->value : null;

                if ($key === 'prefix' && $item->value instanceof String_) {
                    $prefixes[] = $item->value->value;
                } elseif ($key === 'middleware') {
                    foreach ($this->stringListValue($item->value) as $mw) {
                        $middleware[] = $mw;
                    }
                }
            }
        }

        return [$prefixes, $middleware];
    }

    /**
     * The statements inside a group's closure/arrow-function argument, if present.
     *
     * @param  array<Arg>  $args
     * @return list<Stmt>|null
     */
    private function groupClosure(array $args): ?array
    {
        foreach ($args as $arg) {
            $value = $arg->value;

            if ($value instanceof Closure) {
                return array_values($value->stmts);
            }

            if ($value instanceof ArrowFunction) {
                return [new Expression($value->expr)];
            }
        }

        return null;
    }

    /**
     * Emit one Endpoint per HTTP method for a verb route.
     *
     * @param  array{name: ?string, args: array<Arg>}  $verb
     * @param  list<string>  $prefixes
     * @param  list<string>  $middleware
     * @param  list<Endpoint>  $endpoints
     */
    private function emitVerb(array $verb, array $prefixes, array $middleware, ?string $controller, ExtractionContext $context, array &$endpoints): void
    {
        $name = $verb['name'];
        $args = $verb['args'];

        if ($name === 'match') {
            $methods = array_map('strtoupper', $this->stringListArg($args, 0));
            $path = $this->stringArg($args, 1);
            $action = $args[2]->value ?? null;
        } elseif ($name === 'any') {
            $methods = ['ANY'];
            $path = $this->stringArg($args, 0);
            $action = $args[1]->value ?? null;
        } else {
            $methods = [self::VERBS[$name] ?? 'GET'];
            $path = $this->stringArg($args, 0);
            $action = $args[1]->value ?? null;
        }

        $handlerId = $context->symbolId($this->resolveHandler($action, $controller));
        $uri = $this->composeUri($prefixes, $path);

        foreach ($methods as $method) {
            $endpoints[] = $this->makeEndpoint($context, $method, $uri, $handlerId, $middleware);
        }
    }

    /**
     * Expand a `resource` / `apiResource` registration into its action Endpoints,
     * honouring any `->only()` / `->except()` filter.
     *
     * @param  array{name: string, args: array<Arg>}  $resource
     * @param  list<string>  $prefixes
     * @param  list<string>  $middleware
     * @param  list<string>  $only
     * @param  list<string>  $except
     * @param  list<Endpoint>  $endpoints
     */
    private function emitResource(array $resource, array $prefixes, array $middleware, array $only, array $except, ExtractionContext $context, array &$endpoints): void
    {
        $resourceName = $this->stringArg($resource['args'], 0);
        $controller = $this->classArg($resource['args'], 1);

        if ($resourceName === null) {
            return;
        }

        $isApi = $resource['name'] === 'apiResource';
        $param = $this->singular($resourceName);

        foreach (self::RESOURCE_ACTIONS as $action => [$method, $suffix, $apiSafe]) {
            if ($isApi && ! $apiSafe) {
                continue;
            }

            if ($only !== [] && ! in_array($action, $only, true)) {
                continue;
            }

            if (in_array($action, $except, true)) {
                continue;
            }

            $suffix = str_replace('{param}', '{'.$param.'}', $suffix);
            $uri = $this->composeUri($prefixes, $resourceName.$suffix);
            $handlerId = $controller !== null ? $context->symbolId($controller.'::'.$action) : null;

            $endpoints[] = $this->makeEndpoint($context, $method, $uri, $handlerId, $middleware);
        }
    }

    /**
     * Resolve a route action node to a controller-action FQN (`Class::method`),
     * or null for a closure / unresolvable action.
     */
    private function resolveHandler(?Expr $action, ?string $controller): ?string
    {
        if ($action instanceof Array_) {
            $class = isset($action->items[0]) ? $this->itemClass($action->items[0]) : null;
            $method = isset($action->items[1]) ? $this->itemString($action->items[1]) : null;

            return ($class !== null && $method !== null) ? $class.'::'.$method : null;
        }

        if ($action instanceof ClassConstFetch) {
            $class = $this->nameOf($action->class);

            return $class !== null ? $class.'::__invoke' : null;
        }

        if ($action instanceof String_) {
            if (str_contains($action->value, '@')) {
                [$class, $method] = explode('@', $action->value, 2);

                return ltrim($class, '\\').'::'.$method;
            }

            return $controller !== null ? $controller.'::'.$action->value : null;
        }

        return null;
    }

    /**
     * Build an unsaved Endpoint for the Run (deduping middleware, order-preserving).
     *
     * @param  list<string>  $middleware
     */
    private function makeEndpoint(ExtractionContext $context, string $method, string $uri, ?int $handlerId, array $middleware): Endpoint
    {
        return new Endpoint([
            'analysis_run_id' => $context->run->getKey(),
            'http_method' => $method,
            'uri' => $uri,
            'handler_symbol_id' => $handlerId,
            'middleware' => array_values(array_unique($middleware)),
        ]);
    }

    /**
     * Compose a final URI from inherited prefix segments and the route path.
     *
     * @param  list<string>  $prefixes
     */
    private function composeUri(array $prefixes, ?string $path): string
    {
        $segments = [];

        foreach ([...$prefixes, (string) $path] as $part) {
            $part = trim($part, '/');

            if ($part !== '') {
                $segments[] = $part;
            }
        }

        return '/'.implode('/', $segments);
    }

    /**
     * Whether a static-call class operand is the Route facade (bare alias, the
     * facade FQN, or the underlying router).
     */
    private function isRouteFacade(Name|Expr $class): bool
    {
        if (! $class instanceof Name) {
            return false;
        }

        $name = ltrim($class->toString(), '\\');
        $basename = str_contains($name, '\\') ? substr($name, strrpos($name, '\\') + 1) : $name;

        return $basename === 'Route' || $name === 'Illuminate\Routing\Router';
    }

    /**
     * The string form of a method/call name identifier (null when dynamic).
     */
    private function identifier(Identifier|Expr $name): ?string
    {
        return $name instanceof Identifier ? $name->name : null;
    }

    /**
     * The string value of the Nth argument, when it is a string literal.
     *
     * @param  array<Arg>  $args
     */
    private function stringArg(array $args, int $index): ?string
    {
        $value = $args[$index]->value ?? null;

        return $value instanceof String_ ? $value->value : null;
    }

    /**
     * The Nth argument as a list of strings (single literal or an array literal).
     *
     * @param  array<Arg>  $args
     * @return list<string>
     */
    private function stringListArg(array $args, int $index): array
    {
        return $this->stringListValue($args[$index]->value ?? null);
    }

    /**
     * A node coerced to a list of string literals (a single string or array of them).
     *
     * @return list<string>
     */
    private function stringListValue(?Expr $value): array
    {
        if ($value instanceof String_) {
            return [$value->value];
        }

        if ($value instanceof Array_) {
            $strings = [];

            foreach ($value->items as $item) {
                if ($item->value instanceof String_) {
                    $strings[] = $item->value->value;
                }
            }

            return $strings;
        }

        return [];
    }

    /**
     * The class FQN of the Nth argument, when it is a `Class::class` or string.
     *
     * @param  array<Arg>  $args
     */
    private function classArg(array $args, int $index): ?string
    {
        $value = $args[$index]->value ?? null;

        if ($value instanceof ClassConstFetch) {
            return $this->nameOf($value->class);
        }

        if ($value instanceof String_) {
            return ltrim($value->value, '\\');
        }

        return null;
    }

    /**
     * The class FQN referenced by an array item holding a `Class::class`.
     */
    private function itemClass(ArrayItem $item): ?string
    {
        return $item->value instanceof ClassConstFetch ? $this->nameOf($item->value->class) : null;
    }

    /**
     * The string held by an array item.
     */
    private function itemString(ArrayItem $item): ?string
    {
        return $item->value instanceof String_ ? $item->value->value : null;
    }

    /**
     * A resolved (leading-backslash-free) name, or null for a dynamic class operand.
     */
    private function nameOf(Name|Expr $class): ?string
    {
        return $class instanceof Name ? ltrim($class->toString(), '\\') : null;
    }

    /**
     * A naive singular of a resource name for its route parameter (`photos` => `photo`).
     */
    private function singular(string $resource): string
    {
        $segment = str_contains($resource, '.') ? substr($resource, strrpos($resource, '.') + 1) : $resource;

        return str_ends_with($segment, 's') ? substr($segment, 0, -1) : $segment;
    }
}
