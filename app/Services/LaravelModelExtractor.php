<?php

namespace App\Services;

use App\Contracts\ModelExtractor;
use App\Enums\Framework;
use App\Enums\SymbolKind;
use App\Models\AnalyzedModel;
use App\Support\ExtractedSymbol;
use App\Support\ExtractionContext;
use App\Support\SymbolTable;
use PhpParser\Node;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Property;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeFinder;

/**
 * Finds Eloquent model classes statically (ADR-0001/0007) — those whose extends
 * chain reaches a known base model, resolved through the {@see SymbolTable} — and
 * extracts their declared attributes (`$fillable`, `$casts` / `casts()`, `@property`)
 * and relationship methods (`hasMany`/`belongsTo`/`belongsToMany`/`hasOne`/`morph*`)
 * with their target model.
 *
 * Only statically declared hints are surfaced; runtime/magic attributes and DB
 * schema are invisible by design. Abstract base models are skipped (they still
 * serve as resolvable links in a subclass's extends chain). The `$table` name is
 * read but not persisted — the Model has no column for it and the M2 schema is
 * fixed.
 */
class LaravelModelExtractor implements ModelExtractor
{
    /** Base classes that mark a class as a data Model. */
    private const BASE_MODELS = [
        'Illuminate\Database\Eloquent\Model',
        'Illuminate\Foundation\Auth\User',
    ];

    /** Eloquent relationship builder methods => the relationship type recorded. */
    private const RELATIONSHIPS = [
        'hasOne', 'hasMany', 'belongsTo', 'belongsToMany',
        'hasManyThrough', 'hasOneThrough',
        'morphTo', 'morphOne', 'morphMany', 'morphToMany', 'morphedByMany',
    ];

    public function __construct(private NodeFinder $nodeFinder = new NodeFinder) {}

    public function framework(): Framework
    {
        return Framework::Laravel;
    }

    /**
     * @return list<AnalyzedModel>
     */
    public function extract(ExtractionContext $context): array
    {
        /** @var list<AnalyzedModel> $models */
        $models = [];

        foreach ($context->symbols->types() as $type) {
            if ($type->kind !== SymbolKind::ClassKind || ! $type->node instanceof Class_) {
                continue;
            }

            if ($type->node->isAbstract() || ! $this->isEloquentModel($type, $context->symbols)) {
                continue;
            }

            $symbolId = $context->symbolId($type->fullyQualifiedName);

            if ($symbolId === null) {
                continue;
            }

            $models[] = new AnalyzedModel([
                'analysis_run_id' => $context->run->getKey(),
                'symbol_id' => $symbolId,
                'attributes' => $this->attributes($type->node),
                'relationships' => $this->relationships($type->node),
            ]);
        }

        return $models;
    }

    /**
     * Whether a class's extends chain reaches a known base model, resolving each
     * ancestor through the Symbol Table (walks in-source intermediate bases).
     */
    private function isEloquentModel(ExtractedSymbol $type, SymbolTable $symbols): bool
    {
        /** @var list<string> $visited */
        $visited = [];
        $current = $type;

        while ($current !== null) {
            $extends = $current->extends;

            if ($extends === null) {
                return false;
            }

            $extends = ltrim($extends, '\\');

            if (in_array($extends, self::BASE_MODELS, true)) {
                return true;
            }

            if (in_array($extends, $visited, true)) {
                return false;
            }

            $visited[] = $extends;
            $current = $symbols->findType($extends);
        }

        return false;
    }

    /**
     * Declared attribute names from `$fillable`, `$casts` (keys) / `casts()`, and
     * `@property` docblock tags — deduped in that priority order.
     *
     * @return list<string>
     */
    private function attributes(Class_ $class): array
    {
        $names = [];

        foreach ($class->getProperties() as $property) {
            foreach ($this->propertyAttributeNames($property) as $name) {
                $names[] = $name;
            }
        }

        foreach ($this->castsMethodKeys($class) as $name) {
            $names[] = $name;
        }

        foreach ($this->documentedProperties($class) as $name) {
            $names[] = $name;
        }

        return array_values(array_unique($names));
    }

    /**
     * Attribute names contributed by a `$fillable` list or `$casts` map property.
     *
     * @return list<string>
     */
    private function propertyAttributeNames(Property $property): array
    {
        foreach ($property->props as $prop) {
            $name = (string) $prop->name;
            $default = $prop->default;

            if (! $default instanceof Node\Expr\Array_) {
                continue;
            }

            if ($name === 'fillable') {
                return $this->arrayStringValues($default);
            }

            if ($name === 'casts') {
                return $this->arrayStringKeys($default);
            }
        }

        return [];
    }

    /**
     * The keys of an array returned by a `casts()` method (modern Eloquent form).
     *
     * @return list<string>
     */
    private function castsMethodKeys(Class_ $class): array
    {
        $method = $class->getMethod('casts');

        if ($method === null) {
            return [];
        }

        $return = $this->nodeFinder->findFirstInstanceOf($method->stmts ?? [], Return_::class);

        if ($return instanceof Return_ && $return->expr instanceof Node\Expr\Array_) {
            return $this->arrayStringKeys($return->expr);
        }

        return [];
    }

    /**
     * Attribute names documented via `@property` (and read/write variants).
     *
     * @return list<string>
     */
    private function documentedProperties(Class_ $class): array
    {
        $doc = $class->getDocComment()?->getText();

        if ($doc === null) {
            return [];
        }

        preg_match_all('/@property(?:-read|-write)?\s+\S+\s+\$(\w+)/', $doc, $matches);

        return $matches[1];
    }

    /**
     * Relationship descriptors for a model's relationship methods.
     *
     * @return list<array{name: string, type: string, related: string|null}>
     */
    private function relationships(Class_ $class): array
    {
        $relationships = [];

        foreach ($class->getMethods() as $method) {
            if (! $method->isPublic() || $method->isStatic() || $method->params !== []) {
                continue;
            }

            $relationship = $this->relationshipCall($method);

            if ($relationship === null) {
                continue;
            }

            [$type, $related] = $relationship;

            $relationships[] = [
                'name' => (string) $method->name,
                'type' => $type,
                'related' => $related,
            ];
        }

        return $relationships;
    }

    /**
     * The first `$this->hasMany(...)`-style relationship call in a method, as
     * [relationship type, related model FQN|null].
     *
     * @return array{0: string, 1: string|null}|null
     */
    private function relationshipCall(ClassMethod $method): ?array
    {
        /** @var list<MethodCall> $calls */
        $calls = $this->nodeFinder->findInstanceOf($method->stmts ?? [], MethodCall::class);

        foreach ($calls as $call) {
            if (! $call->var instanceof Variable || $call->var->name !== 'this' || ! $call->name instanceof Identifier) {
                continue;
            }

            $type = $call->name->name;

            if (! in_array($type, self::RELATIONSHIPS, true)) {
                continue;
            }

            return [$type, $this->relatedModel($call, $type)];
        }

        return null;
    }

    /**
     * The related model FQN for a relationship call (null for `morphTo` or when the
     * target is not a static `Class::class` / string literal — an unresolved target).
     */
    private function relatedModel(MethodCall $call, string $type): ?string
    {
        if ($type === 'morphTo') {
            return null;
        }

        $first = $call->getArgs()[0]->value ?? null;

        if ($first instanceof ClassConstFetch && $first->class instanceof Node\Name) {
            return ltrim($first->class->toString(), '\\');
        }

        if ($first instanceof String_) {
            return ltrim($first->value, '\\');
        }

        return null;
    }

    /**
     * The string values of an array literal.
     *
     * @return list<string>
     */
    private function arrayStringValues(Node\Expr\Array_ $array): array
    {
        $values = [];

        foreach ($array->items as $item) {
            if ($item->value instanceof String_) {
                $values[] = $item->value->value;
            }
        }

        return $values;
    }

    /**
     * The string keys of an array literal (e.g. the attribute names in `$casts`).
     *
     * @return list<string>
     */
    private function arrayStringKeys(Node\Expr\Array_ $array): array
    {
        $keys = [];

        foreach ($array->items as $item) {
            if ($item->key instanceof String_) {
                $keys[] = $item->key->value;
            }
        }

        return $keys;
    }
}
