<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { GitCompare, Minus, Plus, Pencil } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { comparison as comparisonRoute } from '@/routes/runs';

interface Ref {
    name?: string;
    fqn?: string;
    httpMethod?: string;
    uri?: string;
    kind?: string;
}

interface Change {
    key: string;
    base: Ref;
    head: Ref;
}

interface ChangeSet {
    added: Ref[];
    removed: Ref[];
    changed: Change[];
}

interface Comparison {
    baseRunId: number;
    headRunId: number;
    symbolChanges: ChangeSet;
    endpointChanges: ChangeSet;
    modelChanges: ChangeSet;
    metricDeltas: Record<string, number>;
}

interface AvailableRun {
    id: number;
    ref: string;
    commitSha: string | null;
    finishedAt: string | null;
}

const props = defineProps<{
    repository: { id: number; name: string };
    contextRunId: number;
    selectedBaseId: number | null;
    selectedHeadId: number | null;
    availableRuns: AvailableRun[];
    comparison: Comparison | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Run Comparison' }],
    },
});

const baseId = ref<number | null>(props.selectedBaseId);
const headId = ref<number | null>(props.selectedHeadId);

watch([baseId, headId], ([base, head]) => {
    if (base === null || head === null) {
        return;
    }

    if (base === props.selectedBaseId && head === props.selectedHeadId) {
        return;
    }

    router.get(
        comparisonRoute(props.contextRunId, {
            query: { base, head },
        }).url,
        {},
        { preserveScroll: true, preserveState: false },
    );
});

function runLabel(run: AvailableRun): string {
    const sha = run.commitSha ? ` · ${run.commitSha.slice(0, 8)}` : '';

    return `#${run.id} (${run.ref}${sha})`;
}

function refLabel(ref: Ref): string {
    if (ref.uri) {
        return `${ref.httpMethod ?? ''} ${ref.uri}`.trim();
    }

    return ref.name ?? ref.fqn ?? '—';
}

const nonZeroDeltas = computed(() => {
    if (!props.comparison) {
        return [];
    }

    return Object.entries(props.comparison.metricDeltas)
        .filter(([, delta]) => delta !== 0)
        .map(([key, delta]) => ({ key, delta }));
});

const dimensions = computed(() => {
    if (!props.comparison) {
        return [];
    }

    return [
        { label: 'Symbols', set: props.comparison.symbolChanges },
        { label: 'Endpoints', set: props.comparison.endpointChanges },
        { label: 'Models', set: props.comparison.modelChanges },
    ];
});

const hasChanges = computed(() =>
    dimensions.value.some(
        ({ set }) =>
            set.added.length > 0 ||
            set.removed.length > 0 ||
            set.changed.length > 0,
    ),
);
</script>

<template>
    <div class="flex h-full flex-1 flex-col gap-6 p-4">
        <Head :title="`Compare: ${repository.name}`" />

        <Heading
            :title="`Compare runs — ${repository.name}`"
            description="Diff any two complete runs of this repository across symbols, endpoints, models, and metrics."
        />

        <Card
            v-if="availableRuns.length < 2"
            data-test="comparison-unavailable"
        >
            <CardContent class="py-8 text-center text-sm text-muted-foreground">
                This repository needs at least two complete runs before they can
                be compared. Rerun the analysis to build a second run.
            </CardContent>
        </Card>

        <template v-else>
            <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
                <label class="flex flex-col gap-1 text-sm">
                    <span class="text-muted-foreground">Base run</span>
                    <select
                        v-model.number="baseId"
                        class="rounded-md border bg-background px-3 py-2 text-sm"
                        data-test="base-select"
                    >
                        <option
                            v-for="run in availableRuns"
                            :key="run.id"
                            :value="run.id"
                        >
                            {{ runLabel(run) }}
                        </option>
                    </select>
                </label>

                <GitCompare
                    class="hidden size-5 text-muted-foreground sm:mb-2 sm:block"
                />

                <label class="flex flex-col gap-1 text-sm">
                    <span class="text-muted-foreground">Head run</span>
                    <select
                        v-model.number="headId"
                        class="rounded-md border bg-background px-3 py-2 text-sm"
                        data-test="head-select"
                    >
                        <option
                            v-for="run in availableRuns"
                            :key="run.id"
                            :value="run.id"
                        >
                            {{ runLabel(run) }}
                        </option>
                    </select>
                </label>
            </div>

            <div
                v-if="comparison"
                class="flex flex-col gap-4"
                data-test="comparison-result"
            >
                <!-- Metric deltas -->
                <Card>
                    <CardHeader>
                        <CardTitle class="text-base">Metric changes</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <p
                            v-if="nonZeroDeltas.length === 0"
                            class="text-sm text-muted-foreground"
                        >
                            No metric changes between these runs.
                        </p>
                        <div
                            v-else
                            class="grid gap-2 sm:grid-cols-2 lg:grid-cols-4"
                        >
                            <div
                                v-for="delta in nonZeroDeltas"
                                :key="delta.key"
                                class="flex items-center justify-between rounded-md border px-3 py-2 text-sm"
                            >
                                <span class="text-muted-foreground">{{
                                    delta.key
                                }}</span>
                                <span
                                    class="font-semibold"
                                    :class="
                                        delta.delta > 0
                                            ? 'text-emerald-600 dark:text-emerald-400'
                                            : 'text-destructive'
                                    "
                                >
                                    {{ delta.delta > 0 ? '+' : ''
                                    }}{{ delta.delta }}
                                </span>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                <p
                    v-if="!hasChanges"
                    class="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground"
                    data-test="no-changes"
                >
                    No symbol, endpoint, or model changes between these runs.
                </p>

                <Card v-for="dimension in dimensions" :key="dimension.label">
                    <CardHeader>
                        <CardTitle class="flex items-center gap-2 text-base">
                            {{ dimension.label }}
                            <span class="flex gap-1">
                                <Badge variant="secondary"
                                    >+{{ dimension.set.added.length }}</Badge
                                >
                                <Badge variant="secondary"
                                    >−{{ dimension.set.removed.length }}</Badge
                                >
                                <Badge variant="secondary"
                                    >~{{ dimension.set.changed.length }}</Badge
                                >
                            </span>
                        </CardTitle>
                    </CardHeader>
                    <CardContent class="grid gap-4 lg:grid-cols-3">
                        <div>
                            <p
                                class="mb-2 flex items-center gap-1 text-xs font-medium text-emerald-600 dark:text-emerald-400"
                            >
                                <Plus class="size-3" /> Added
                            </p>
                            <ul class="flex flex-col gap-1 text-sm">
                                <li
                                    v-for="(item, i) in dimension.set.added"
                                    :key="`a-${i}`"
                                    class="truncate"
                                    :title="item.fqn ?? item.uri"
                                >
                                    {{ refLabel(item) }}
                                </li>
                                <li
                                    v-if="dimension.set.added.length === 0"
                                    class="text-muted-foreground"
                                >
                                    None
                                </li>
                            </ul>
                        </div>
                        <div>
                            <p
                                class="mb-2 flex items-center gap-1 text-xs font-medium text-destructive"
                            >
                                <Minus class="size-3" /> Removed
                            </p>
                            <ul class="flex flex-col gap-1 text-sm">
                                <li
                                    v-for="(item, i) in dimension.set.removed"
                                    :key="`r-${i}`"
                                    class="truncate"
                                    :title="item.fqn ?? item.uri"
                                >
                                    {{ refLabel(item) }}
                                </li>
                                <li
                                    v-if="dimension.set.removed.length === 0"
                                    class="text-muted-foreground"
                                >
                                    None
                                </li>
                            </ul>
                        </div>
                        <div>
                            <p
                                class="mb-2 flex items-center gap-1 text-xs font-medium text-amber-600 dark:text-amber-400"
                            >
                                <Pencil class="size-3" /> Changed
                            </p>
                            <ul class="flex flex-col gap-1 text-sm">
                                <li
                                    v-for="(item, i) in dimension.set.changed"
                                    :key="`c-${i}`"
                                    class="truncate"
                                    :title="item.key"
                                >
                                    {{ refLabel(item.head) }}
                                </li>
                                <li
                                    v-if="dimension.set.changed.length === 0"
                                    class="text-muted-foreground"
                                >
                                    None
                                </li>
                            </ul>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </template>
    </div>
</template>
