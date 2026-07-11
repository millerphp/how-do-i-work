<?php

namespace App\Services;

use App\Enums\SymbolKind;
use App\Enums\Visibility;
use App\Support\ExtractedSymbol;
use App\Support\ParsedFile;
use PhpParser\Modifiers;
use PhpParser\Node;
use PhpParser\Node\ComplexType;
use PhpParser\Node\Identifier;
use PhpParser\Node\IntersectionType;
use PhpParser\Node\Name;
use PhpParser\Node\NullableType;
use PhpParser\Node\Param;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Enum_;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\Interface_;
use PhpParser\Node\Stmt\Property;
use PhpParser\Node\UnionType;
use PhpParser\NodeFinder;

/**
 * Extracts {@see ExtractedSymbol}s from a parsed file's AST — classes,
 * interfaces, traits, enums, free functions, and their methods/properties —
 * with namespaces, FQNs, visibility, ownership, class-like relationships, and
 * declared + PHPDoc type slots. Reads the tree only; never executes it
 * (ADR-0001).
 *
 * Each class-like is emitted before its members so that persistence can wire up
 * `parent_symbol_id` in a single forward pass.
 */
class SymbolExtractor
{
    public function __construct(private NodeFinder $nodeFinder = new NodeFinder) {}

    /**
     * Extract every Symbol declared in the file, in a parent-before-member order.
     *
     * @return list<ExtractedSymbol>
     */
    public function extract(ParsedFile $file): array
    {
        $symbols = [];

        /** @var list<ClassLike> $classLikes */
        $classLikes = $this->nodeFinder->findInstanceOf($file->ast, ClassLike::class);

        foreach ($classLikes as $classLike) {
            if ($classLike->name === null || $classLike->namespacedName === null) {
                continue; // anonymous class — no fully-qualified name to index.
            }

            $fqn = $classLike->namespacedName->toString();

            $symbols[] = $this->makeType($classLike, $fqn);

            foreach ($this->makeMembers($classLike, $fqn) as $member) {
                $symbols[] = $member;
            }
        }

        /** @var list<Function_> $functions */
        $functions = $this->nodeFinder->findInstanceOf($file->ast, Function_::class);

        foreach ($functions as $function) {
            if ($function->namespacedName === null) {
                continue;
            }

            $symbols[] = $this->makeFunction($function);
        }

        return $symbols;
    }

    /**
     * Build the class-like type Symbol with its inheritance relationships.
     */
    private function makeType(ClassLike $classLike, string $fqn): ExtractedSymbol
    {
        [$kind, $extends, $implements] = $this->classifyType($classLike);

        return new ExtractedSymbol(
            kind: $kind,
            name: (string) $classLike->name,
            namespace: $this->namespaceOf($fqn),
            fullyQualifiedName: $fqn,
            visibility: null,
            parentFqn: null,
            extends: $extends,
            implements: $implements,
            usesTraits: $this->traitUsesOf($classLike),
            node: $classLike,
        );
    }

    /**
     * Determine kind, parent class, and implemented/extended interfaces.
     *
     * An interface's parent interfaces are recorded under `implements` (the
     * Symbol model has a single scalar `extends`, reserved for a class parent);
     * the Symbol Table treats both as parents for implementer fan-out.
     *
     * @return array{0: SymbolKind, 1: ?string, 2: list<string>}
     */
    private function classifyType(ClassLike $classLike): array
    {
        if ($classLike instanceof Class_) {
            return [
                SymbolKind::ClassKind,
                $classLike->extends?->toString(),
                $this->namesToStrings($classLike->implements),
            ];
        }

        if ($classLike instanceof Interface_) {
            return [SymbolKind::Interface, null, $this->namesToStrings($classLike->extends)];
        }

        if ($classLike instanceof Enum_) {
            return [SymbolKind::Enum, null, $this->namesToStrings($classLike->implements)];
        }

        return [SymbolKind::Trait, null, []];
    }

    /**
     * Build method and property Symbols owned by a class-like type.
     *
     * @return list<ExtractedSymbol>
     */
    private function makeMembers(ClassLike $classLike, string $ownerFqn): array
    {
        $namespace = $this->namespaceOf($ownerFqn);
        $members = [];

        foreach ($classLike->getMethods() as $method) {
            $members[] = $this->makeMethod($method, $ownerFqn, $namespace);

            foreach ($this->makePromotedProperties($method, $ownerFqn, $namespace) as $promoted) {
                $members[] = $promoted;
            }
        }

        foreach ($classLike->getProperties() as $property) {
            foreach ($this->makeProperties($property, $ownerFqn, $namespace) as $declared) {
                $members[] = $declared;
            }
        }

        return $members;
    }

    /**
     * Build a method Symbol, merging declared and PHPDoc parameter/return types.
     */
    private function makeMethod(ClassMethod $method, string $ownerFqn, ?string $namespace): ExtractedSymbol
    {
        $name = (string) $method->name;
        $doc = $this->docComment($method);

        return new ExtractedSymbol(
            kind: SymbolKind::Method,
            name: $name,
            namespace: $namespace,
            fullyQualifiedName: $ownerFqn.'::'.$name,
            visibility: $this->visibilityOf($method->flags),
            parentFqn: $ownerFqn,
            extends: null,
            implements: [],
            usesTraits: [],
            returnTypes: $this->mergeTypes(
                $this->typeToStrings($method->returnType),
                $this->docReturnTypes($doc),
            ),
            parameterTypes: $this->parameterTypes($method->params, $doc),
            node: $method,
        );
    }

    /**
     * Build a free-standing function Symbol.
     */
    private function makeFunction(Function_ $function): ExtractedSymbol
    {
        $fqn = $function->namespacedName?->toString() ?? (string) $function->name;
        $doc = $this->docComment($function);

        return new ExtractedSymbol(
            kind: SymbolKind::Function,
            name: (string) $function->name,
            namespace: $this->namespaceOf($fqn),
            fullyQualifiedName: $fqn,
            visibility: null,
            parentFqn: null,
            extends: null,
            implements: [],
            usesTraits: [],
            returnTypes: $this->mergeTypes(
                $this->typeToStrings($function->returnType),
                $this->docReturnTypes($doc),
            ),
            parameterTypes: $this->parameterTypes($function->params, $doc),
            node: $function,
        );
    }

    /**
     * Build property Symbols for a (possibly multi-name) property declaration.
     *
     * @return list<ExtractedSymbol>
     */
    private function makeProperties(Property $property, string $ownerFqn, ?string $namespace): array
    {
        $doc = $this->docComment($property);
        $types = $this->mergeTypes(
            $this->typeToStrings($property->type),
            $this->docVarTypes($doc),
        );

        $properties = [];

        foreach ($property->props as $item) {
            $name = (string) $item->name;

            $properties[] = new ExtractedSymbol(
                kind: SymbolKind::Property,
                name: $name,
                namespace: $namespace,
                fullyQualifiedName: $ownerFqn.'::$'.$name,
                visibility: $this->visibilityOf($property->flags),
                parentFqn: $ownerFqn,
                extends: null,
                implements: [],
                usesTraits: [],
                propertyTypes: $types,
                node: $property,
            );
        }

        return $properties;
    }

    /**
     * Build property Symbols for constructor-promoted parameters.
     *
     * @return list<ExtractedSymbol>
     */
    private function makePromotedProperties(ClassMethod $method, string $ownerFqn, ?string $namespace): array
    {
        if ((string) $method->name !== '__construct') {
            return [];
        }

        $properties = [];

        foreach ($method->params as $param) {
            if ($param->flags === 0 || ! $param->var instanceof Node\Expr\Variable || ! is_string($param->var->name)) {
                continue;
            }

            $name = $param->var->name;

            $properties[] = new ExtractedSymbol(
                kind: SymbolKind::Property,
                name: $name,
                namespace: $namespace,
                fullyQualifiedName: $ownerFqn.'::$'.$name,
                visibility: $this->visibilityOf($param->flags),
                parentFqn: $ownerFqn,
                extends: null,
                implements: [],
                usesTraits: [],
                propertyTypes: $this->typeToStrings($param->type),
                node: $param,
            );
        }

        return $properties;
    }

    /**
     * Merge declared and PHPDoc parameter types keyed by parameter name.
     *
     * @param  array<int, Param>  $params
     * @return array<string, list<string>>
     */
    private function parameterTypes(array $params, ?string $doc): array
    {
        $docTypes = $this->docParamTypes($doc);
        $types = [];

        foreach ($params as $param) {
            if (! $param->var instanceof Node\Expr\Variable || ! is_string($param->var->name)) {
                continue;
            }

            $name = $param->var->name;

            $types[$name] = $this->mergeTypes(
                $this->typeToStrings($param->type),
                $docTypes[$name] ?? [],
            );
        }

        return $types;
    }

    /**
     * Resolve the visibility encoded in a member's modifier flags.
     */
    private function visibilityOf(int $flags): Visibility
    {
        if (($flags & Modifiers::PRIVATE) !== 0) {
            return Visibility::Private;
        }

        if (($flags & Modifiers::PROTECTED) !== 0) {
            return Visibility::Protected;
        }

        return Visibility::Public;
    }

    /**
     * Collect the FQNs of every trait used by the type.
     *
     * @return list<string>
     */
    private function traitUsesOf(ClassLike $classLike): array
    {
        $traits = [];

        foreach ($classLike->getTraitUses() as $use) {
            foreach ($this->namesToStrings($use->traits) as $trait) {
                $traits[] = $trait;
            }
        }

        return $traits;
    }

    /**
     * The namespace portion of a fully-qualified name (null when global).
     */
    private function namespaceOf(string $fqn): ?string
    {
        $position = strrpos($fqn, '\\');

        return $position === false ? null : substr($fqn, 0, $position);
    }

    /**
     * Reduce a list of Name nodes to their string form.
     *
     * @param  array<int, Name>  $names
     * @return list<string>
     */
    private function namesToStrings(array $names): array
    {
        return array_values(array_map(static fn (Name $name): string => $name->toString(), $names));
    }

    /**
     * Reduce a type declaration node to its candidate type strings, flattening
     * nullable/union/intersection types.
     *
     * @return list<string>
     */
    private function typeToStrings(Identifier|Name|ComplexType|null $type): array
    {
        if ($type === null) {
            return [];
        }

        if ($type instanceof Identifier) {
            return [$type->name];
        }

        if ($type instanceof Name) {
            return [$type->toString()];
        }

        if ($type instanceof NullableType) {
            return $this->typeToStrings($type->type);
        }

        if ($type instanceof UnionType || $type instanceof IntersectionType) {
            $strings = [];

            foreach ($type->types as $part) {
                foreach ($this->typeToStrings($part) as $string) {
                    $strings[] = $string;
                }
            }

            return $strings;
        }

        return [];
    }

    /**
     * Merge two type-string lists, removing empties and duplicates.
     *
     * @param  list<string>  $declared
     * @param  list<string>  $documented
     * @return list<string>
     */
    private function mergeTypes(array $declared, array $documented): array
    {
        return array_values(array_unique(array_filter(
            [...$declared, ...$documented],
            static fn (string $type): bool => $type !== '',
        )));
    }

    /**
     * The raw PHPDoc text attached to a node, if any.
     */
    private function docComment(Node $node): ?string
    {
        return $node->getDocComment()?->getText();
    }

    /**
     * Parse `@param` type hints keyed by parameter name.
     *
     * @return array<string, list<string>>
     */
    private function docParamTypes(?string $doc): array
    {
        if ($doc === null) {
            return [];
        }

        preg_match_all('/@param\s+([^\s]+)\s+\$(\w+)/', $doc, $matches, PREG_SET_ORDER);

        $types = [];

        foreach ($matches as $match) {
            $types[$match[2]] = $this->splitDocType($match[1]);
        }

        return $types;
    }

    /**
     * Parse the `@return` type hint.
     *
     * @return list<string>
     */
    private function docReturnTypes(?string $doc): array
    {
        if ($doc === null || preg_match('/@return\s+([^\s]+)/', $doc, $match) !== 1) {
            return [];
        }

        return $this->splitDocType($match[1]);
    }

    /**
     * Parse `@var` type hints on a property.
     *
     * @return list<string>
     */
    private function docVarTypes(?string $doc): array
    {
        if ($doc === null || preg_match('/@var\s+([^\s]+)/', $doc, $match) !== 1) {
            return [];
        }

        return $this->splitDocType($match[1]);
    }

    /**
     * Split a PHPDoc type expression into candidate parts, dropping nullability
     * markers and generic argument lists (e.g. `?Foo|Bar<int>` => [Foo, Bar]).
     *
     * @return list<string>
     */
    private function splitDocType(string $type): array
    {
        $type = ltrim($type, '?');
        $type = (string) preg_replace('/<.*$/', '', $type);

        $parts = preg_split('/[|&]/', $type) ?: [];

        return array_values(array_filter(
            array_map(static fn (string $part): string => ltrim(trim($part), '\\'), $parts),
            static fn (string $part): bool => $part !== '' && strtolower($part) !== 'null',
        ));
    }
}
