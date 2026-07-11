<script setup lang="ts">
import { Check, Copy, Maximize, Minus, Plus, TriangleAlert } from '@lucide/vue';
import mermaid from 'mermaid';
import { computed, onMounted, ref, watch } from 'vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useAppearance } from '@/composables/useAppearance';

interface DiagramProp {
    type: string;
    source: string;
    truncated: boolean;
    omittedNote: string | null;
}

const props = defineProps<{
    diagrams: DiagramProp[];
}>();

const TYPE_LABELS: Record<string, string> = {
    class: 'Class Diagram',
    'call-graph': 'Call Graph',
    model: 'Model (ER)',
    'route-map': 'Route Map',
};

const { resolvedAppearance } = useAppearance();

const activeType = ref<string>(props.diagrams[0]?.type ?? '');
const renderedSvg = ref<string>('');
const renderError = ref<string | null>(null);
const copied = ref(false);

// Pan & zoom state for the rendered diagram.
const scale = ref(1);
const translateX = ref(0);
const translateY = ref(0);
const isPanning = ref(false);
let panStartX = 0;
let panStartY = 0;

const activeDiagram = computed<DiagramProp | undefined>(() =>
    props.diagrams.find((diagram) => diagram.type === activeType.value),
);

function typeLabel(type: string): string {
    return TYPE_LABELS[type] ?? type;
}

function resetView(): void {
    scale.value = 1;
    translateX.value = 0;
    translateY.value = 0;
}

function zoomIn(): void {
    scale.value = Math.min(scale.value * 1.2, 5);
}

function zoomOut(): void {
    scale.value = Math.max(scale.value / 1.2, 0.2);
}

function onWheel(event: WheelEvent): void {
    if (event.deltaY < 0) {
        zoomIn();
    } else {
        zoomOut();
    }
}

function startPan(event: MouseEvent): void {
    isPanning.value = true;
    panStartX = event.clientX - translateX.value;
    panStartY = event.clientY - translateY.value;
}

function onPan(event: MouseEvent): void {
    if (!isPanning.value) {
        return;
    }

    translateX.value = event.clientX - panStartX;
    translateY.value = event.clientY - panStartY;
}

function endPan(): void {
    isPanning.value = false;
}

async function copySource(): Promise<void> {
    const source = activeDiagram.value?.source;

    if (!source) {
        return;
    }

    try {
        await navigator.clipboard.writeText(source);
        copied.value = true;
        window.setTimeout(() => {
            copied.value = false;
        }, 1500);
    } catch {
        copied.value = false;
    }
}

// Render is isolated in its own try/catch so a Mermaid parse/render failure can
// never bubble up and crash the surrounding dashboard (diagram-viewer.md). On
// failure we surface the error and fall back to the raw source, never a blank
// pane.
async function renderDiagram(): Promise<void> {
    const diagram = activeDiagram.value;

    renderError.value = null;
    renderedSvg.value = '';

    if (!diagram) {
        return;
    }

    const renderId = `mermaid-${diagram.type}-${Date.now()}`;

    try {
        mermaid.initialize({
            startOnLoad: false,
            securityLevel: 'strict',
            theme: resolvedAppearance.value === 'dark' ? 'dark' : 'default',
        });

        const { svg } = await mermaid.render(renderId, diagram.source);
        renderedSvg.value = svg;
        resetView();
    } catch (error) {
        renderError.value =
            error instanceof Error
                ? error.message
                : 'The diagram could not be rendered.';
        renderedSvg.value = '';

        // Mermaid may leave an orphan error node in the DOM on failure; remove it.
        document.getElementById(renderId)?.remove();
        document.getElementById(`d${renderId}`)?.remove();
    }
}

onMounted(renderDiagram);
watch([activeType, resolvedAppearance], renderDiagram);
</script>

<template>
    <div class="flex flex-col gap-4">
        <div
            v-if="diagrams.length === 0"
            class="rounded-lg border border-dashed p-8 text-center text-sm text-muted-foreground"
        >
            No diagrams were generated for this run.
        </div>

        <template v-else>
            <div class="flex flex-wrap items-center gap-2">
                <Button
                    v-for="diagram in diagrams"
                    :key="diagram.type"
                    type="button"
                    size="sm"
                    :variant="
                        diagram.type === activeType ? 'default' : 'outline'
                    "
                    @click="activeType = diagram.type"
                >
                    {{ typeLabel(diagram.type) }}
                </Button>

                <div class="ml-auto flex items-center gap-1">
                    <Button
                        type="button"
                        size="icon"
                        variant="outline"
                        title="Zoom out"
                        @click="zoomOut"
                    >
                        <Minus class="size-4" />
                    </Button>
                    <Button
                        type="button"
                        size="icon"
                        variant="outline"
                        title="Zoom in"
                        @click="zoomIn"
                    >
                        <Plus class="size-4" />
                    </Button>
                    <Button
                        type="button"
                        size="icon"
                        variant="outline"
                        title="Fit to view"
                        @click="resetView"
                    >
                        <Maximize class="size-4" />
                    </Button>
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        @click="copySource"
                    >
                        <component :is="copied ? Check : Copy" class="size-4" />
                        {{ copied ? 'Copied' : 'Copy source' }}
                    </Button>
                </div>
            </div>

            <p
                v-if="activeDiagram?.truncated"
                class="text-xs text-muted-foreground"
            >
                {{
                    activeDiagram?.omittedNote ??
                    'This diagram was truncated for readability.'
                }}
            </p>

            <div
                v-if="renderError"
                class="flex flex-col gap-3 rounded-lg border border-destructive/40 bg-destructive/5 p-4"
                data-test="diagram-render-error"
            >
                <div
                    class="flex items-center gap-2 text-sm font-medium text-destructive"
                >
                    <TriangleAlert class="size-4" />
                    This diagram could not be rendered
                </div>
                <p class="text-xs text-muted-foreground">
                    {{ renderError }}
                </p>
                <pre
                    class="max-h-80 overflow-auto rounded-md bg-muted p-3 text-xs"
                ><code>{{ activeDiagram?.source }}</code></pre>
            </div>

            <div
                v-else
                class="relative h-[28rem] overflow-hidden rounded-lg border bg-background"
                :class="isPanning ? 'cursor-grabbing' : 'cursor-grab'"
                @wheel.prevent="onWheel"
                @mousedown="startPan"
                @mousemove="onPan"
                @mouseup="endPan"
                @mouseleave="endPan"
            >
                <div
                    v-if="renderedSvg"
                    class="absolute top-1/2 left-1/2 origin-center"
                    :style="{
                        transform: `translate(-50%, -50%) translate(${translateX}px, ${translateY}px) scale(${scale})`,
                    }"
                    v-html="renderedSvg"
                />
                <div
                    v-else
                    class="flex h-full items-center justify-center text-sm text-muted-foreground"
                >
                    <Badge variant="secondary">Rendering diagram…</Badge>
                </div>
            </div>
        </template>
    </div>
</template>
