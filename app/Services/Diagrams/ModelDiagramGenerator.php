<?php

namespace App\Services\Diagrams;

use App\Enums\DiagramType;
use App\Models\AnalysisRun;
use App\Models\AnalyzedModel;
use App\Support\GeneratedDiagram;
use App\Support\Mermaid;
use Illuminate\Support\Arr;

/**
 * Renders a Run's Models as a Mermaid `erDiagram` (diagram-format.md): each Model
 * is an entity carrying its declared attributes, and each relationship becomes an
 * ER edge whose cardinality reflects the Eloquent relationship type. Related
 * targets that are not themselves in-source Models still appear as bare entities
 * so the relationship stays visible.
 */
class ModelDiagramGenerator
{
    public function generate(AnalysisRun $run): GeneratedDiagram
    {
        $models = $run->analyzedModels()
            ->with('backingClass')
            ->get()
            ->sortBy(fn (AnalyzedModel $model): string => $model->backingClass->fully_qualified_name)
            ->values();

        if ($models->isEmpty()) {
            return new GeneratedDiagram(
                DiagramType::Model,
                "erDiagram\n    NoModels {\n        string note\n    }",
            );
        }

        $blocks = [];
        $relations = [];

        foreach ($models as $model) {
            /** @var AnalyzedModel $model */
            $entity = Mermaid::label($model->backingClass->fully_qualified_name);

            // The `attributes` column is read through Eloquent's magic accessor
            // (it shadows the model's internal bag), so normalise to a list.
            $attributeLines = [];
            foreach (Arr::wrap($model->attributes) as $attribute) {
                $attributeLines[] = '        string '.$this->attributeName((string) $attribute);
            }

            $blocks[] = "    {$entity} {\n".implode("\n", $attributeLines)."\n    }";

            foreach ($model->relationships ?? [] as $relationship) {
                if (! is_array($relationship)) {
                    continue;
                }

                $related = isset($relationship['related']) ? (string) $relationship['related'] : null;

                if ($related === null || $related === '') {
                    continue;
                }

                $type = isset($relationship['type']) ? (string) $relationship['type'] : 'related';
                $cardinality = $this->cardinality($type);
                $relatedEntity = Mermaid::label($related);

                $relations[] = "    {$entity} {$cardinality} {$relatedEntity} : ".Mermaid::label($type);
            }
        }

        $source = "erDiagram\n".implode("\n", array_merge($blocks, $relations));

        return new GeneratedDiagram(DiagramType::Model, $source);
    }

    /**
     * Sanitise an attribute name to the simple token an erDiagram attribute row
     * requires (the type column is a coarse `string` since exact DB types are
     * not statically known).
     */
    private function attributeName(string $name): string
    {
        $sanitised = preg_replace('/[^A-Za-z0-9_]/', '_', $name) ?? '';

        return $sanitised === '' ? 'attribute' : $sanitised;
    }

    /**
     * Map an Eloquent relationship type to an ER cardinality notation.
     */
    private function cardinality(string $type): string
    {
        return match ($type) {
            'hasOne', 'morphOne' => '||--o|',
            'belongsTo', 'morphTo' => '}o--||',
            default => '||--o{',
        };
    }
}
