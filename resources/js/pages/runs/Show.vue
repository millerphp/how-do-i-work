<script setup lang="ts">
import { Deferred, Head, Link, router, usePoll } from '@inertiajs/vue3';
import {
    Download,
    FileText,
    GitCompare,
    RefreshCw,
    Search,
    TriangleAlert,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import DiagramViewer from '@/components/DiagramViewer.vue';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { store as rerunRepository } from '@/routes/repositories/runs';
import { comparison, report } from '@/routes/runs';

interface SymbolRef {
    name: string;
    fqn: string;
}

interface Endpoint {
    httpMethod: string;
    uri: string;
    handler: SymbolRef | null;
    middleware: string[];
}

interface Relationship {
    name?: string;
    type?: string;
    related?: string;
}

interface AnalyzedModel {
    name: string;
    fqn: string;
    attributes: string[];
    relationships: Relationship[];
}

interface SymbolRow {
    id: number;
    name: string;
    fqn: string;
    namespace: string | null;
    kind: string;
    visibility: string | null;
}

interface SymbolPage {
    data: SymbolRow[];
    currentPage: number;
    lastPage: number;
    total: number;
    search: string;
}

interface DiagramProp {
    type: string;
    source: string;
    truncated: boolean;
    omittedNote: string | null;
}

interface Run {
    id: number;
    repositoryId: number;
    repositoryName: string;
    status: string;
    ref: string;
    commitSha: string | null;
    startedAt: string | null;
    finishedAt: string | null;
    error: string | null;
    metrics: Record<string, number>;
    endpoints: Endpoint[];
    models: AnalyzedModel[];
    symbols?: SymbolPage;
    diagrams?: DiagramProp[];
    report: { available: boolean; generatedAt: string | null };
    previousRunId: number | null;
}

const props = defineProps<{
    run: Run;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Analysis Run' }],
    },
});

const IN_PROGRESS = ['queued', 'reading', 'mapping', 'diagramming'];
const STAGES = ['queued', 'reading', 'mapping', 'diagramming'];

const isInProgress = computed(() => IN_PROGRESS.includes(props.run.status));
const isComplete = computed(() => props.run.status === 'complete');
const isFailed = computed(() => props.run.status === 'failed');

// Poll while the Run is non-terminal; stop and refresh once it settles so the
// deferred Code Map props are registered and load (analysis-dashboard.md).
const { stop } = usePoll(
    2500,
    { only: ['run'] },
    { autoStart: isInProgress.value },
);

watch(
    () => props.run.status,
    (status) => {
        if (!IN_PROGRESS.includes(status)) {
            stop();

            if (status === 'complete') {
                router.reload();
            }
        }
    },
);

const METRIC_LABELS: Record<string, string> = {
    source_files: 'Source files',
    loc: 'Lines of code',
    classes: 'Classes',
    interfaces: 'Interfaces',
    traits: 'Traits',
    enums: 'Enums',
    methods: 'Methods',
    functions: 'Functions',
    endpoints: 'Endpoints',
    models: 'Models',
    call_edges: 'Call edges',
    calls_direct: 'Direct calls',
    calls_inferred: 'Inferred calls',
    calls_polymorphic: 'Polymorphic calls',
    calls_external: 'External calls',
    calls_unresolved: 'Unresolved calls',
};

const HEADLINE_METRICS = [
    'source_files',
    'loc',
    'classes',
    'methods',
    'endpoints',
    'models',
    'call_edges',
    'functions',
];

const headlineMetrics = computed(() =>
    HEADLINE_METRICS.map((key) => ({
        key,
        label: METRIC_LABELS[key] ?? key,
        value: props.run.metrics[key] ?? 0,
    })),
);

type TabKey =
    'overview' | 'symbols' | 'endpoints' | 'models' | 'diagrams' | 'changes';

const TABS: { key: TabKey; label: string }[] = [
    { key: 'overview', label: 'Overview' },
    { key: 'symbols', label: 'Symbols' },
    { key: 'endpoints', label: 'Endpoints' },
    { key: 'models', label: 'Models' },
    { key: 'diagrams', label: 'Diagrams' },
    { key: 'changes', label: 'Changes' },
];

const activeTab = ref<TabKey>('overview');

function statusVariant(
    status: string,
): 'default' | 'secondary' | 'destructive' | 'outline' {
    if (status === 'complete') {
        return 'default';
    }

    if (status === 'failed') {
        return 'destructive';
    }

    return 'secondary';
}

function statusLabel(status: string): string {
    return status.charAt(0).toUpperCase() + status.slice(1);
}

// --- Symbol search & pagination (deferred prop, reloaded in place). ---
const symbolSearch = ref(props.run.symbols?.search ?? '');
let searchTimer: ReturnType<typeof setTimeout> | undefined;

function reloadSymbols(page: number): void {
    router.reload({
        only: ['run.symbols'],
        data: {
            symbolSearch: symbolSearch.value,
            symbolPage: page,
        },
    });
}

watch(symbolSearch, () => {
    window.clearTimeout(searchTimer);
    searchTimer = window.setTimeout(() => reloadSymbols(1), 300);
});

function goToPage(page: number): void {
    reloadSymbols(page);
}

const reportUrl = computed(() => report(props.run.id).url);
</script>

<template>
    <div class="flex h-full flex-1 flex-col gap-6 p-4">
        <Head :title="`Run: ${run.repositoryName}`" />

        <div
            class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between"
        >
            <Heading
                :title="run.repositoryName"
                :description="`Ref ${run.ref}${run.commitSha ? ` · ${run.commitSha.slice(0, 12)}` : ''}`"
            />

            <div class="flex flex-wrap items-center gap-2">
                <Badge :variant="statusVariant(run.status)">
                    {{ statusLabel(run.status) }}
                </Badge>

                <a
                    v-if="run.report.available"
                    :href="reportUrl"
                    data-test="download-report"
                >
                    <Button variant="outline" size="sm">
                        <Download class="size-4" />
                        Report
                    </Button>
                </a>

                <Link
                    :href="rerunRepository(run.repositoryId).url"
                    method="post"
                    as="button"
                    data-test="rerun-button"
                >
                    <Button variant="outline" size="sm" as="span">
                        <RefreshCw class="size-4" />
                        Rerun
                    </Button>
                </Link>
            </div>
        </div>

        <!-- In-progress: live status + skeletons, kept updated by polling. -->
        <Card v-if="isInProgress" data-test="run-progress">
            <CardHeader>
                <CardTitle class="flex items-center gap-2">
                    <RefreshCw class="size-4 animate-spin" />
                    Analyzing…
                </CardTitle>
            </CardHeader>
            <CardContent class="flex flex-col gap-4">
                <div class="flex flex-wrap gap-2">
                    <Badge
                        v-for="stage in STAGES"
                        :key="stage"
                        :variant="stage === run.status ? 'default' : 'outline'"
                    >
                        {{ statusLabel(stage) }}
                    </Badge>
                </div>
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <Skeleton v-for="n in 8" :key="n" class="h-20 w-full" />
                </div>
            </CardContent>
        </Card>

        <!-- Failed: surface the error + offer a rerun. -->
        <Card
            v-else-if="isFailed"
            class="border-destructive/40"
            data-test="run-failed"
        >
            <CardHeader>
                <CardTitle class="flex items-center gap-2 text-destructive">
                    <TriangleAlert class="size-4" />
                    Analysis failed
                </CardTitle>
            </CardHeader>
            <CardContent class="flex flex-col gap-4">
                <p class="text-sm text-muted-foreground">
                    {{ run.error ?? 'The analysis failed unexpectedly.' }}
                </p>
                <div>
                    <Link
                        :href="rerunRepository(run.repositoryId).url"
                        method="post"
                        as="button"
                    >
                        <Button variant="default" size="sm" as="span">
                            <RefreshCw class="size-4" />
                            Rerun analysis
                        </Button>
                    </Link>
                </div>
            </CardContent>
        </Card>

        <!-- Complete: the browsable Code Map. -->
        <div v-else-if="isComplete" class="flex flex-col gap-4">
            <div class="flex flex-wrap gap-1 border-b" data-test="run-tabs">
                <button
                    v-for="tab in TABS"
                    :key="tab.key"
                    type="button"
                    class="border-b-2 px-3 py-2 text-sm font-medium transition-colors"
                    :class="
                        activeTab === tab.key
                            ? 'border-primary text-foreground'
                            : 'border-transparent text-muted-foreground hover:text-foreground'
                    "
                    @click="activeTab = tab.key"
                >
                    {{ tab.label }}
                </button>
            </div>

            <!-- Overview -->
            <section
                v-show="activeTab === 'overview'"
                class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4"
                data-test="tab-overview"
            >
                <Card v-for="metric in headlineMetrics" :key="metric.key">
                    <CardContent class="py-4">
                        <p class="text-xs text-muted-foreground">
                            {{ metric.label }}
                        </p>
                        <p class="text-2xl font-semibold">
                            {{ metric.value.toLocaleString() }}
                        </p>
                    </CardContent>
                </Card>
            </section>

            <!-- Symbols (deferred + searchable + paginated) -->
            <section
                v-show="activeTab === 'symbols'"
                class="flex flex-col gap-3"
                data-test="tab-symbols"
            >
                <div class="relative max-w-sm">
                    <Search
                        class="absolute top-2.5 left-2 size-4 text-muted-foreground"
                    />
                    <Input
                        v-model="symbolSearch"
                        placeholder="Search symbols…"
                        class="pl-8"
                    />
                </div>

                <Deferred data="run.symbols">
                    <template #fallback>
                        <div class="flex flex-col gap-2">
                            <Skeleton
                                v-for="n in 8"
                                :key="n"
                                class="h-10 w-full"
                            />
                        </div>
                    </template>

                    <div class="flex flex-col gap-3">
                        <div class="overflow-x-auto rounded-lg border">
                            <table class="w-full text-sm">
                                <thead
                                    class="bg-muted/50 text-left text-xs text-muted-foreground"
                                >
                                    <tr>
                                        <th class="px-3 py-2">Name</th>
                                        <th class="px-3 py-2">Kind</th>
                                        <th class="px-3 py-2">Namespace</th>
                                        <th class="px-3 py-2">Visibility</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr
                                        v-for="symbol in run.symbols?.data"
                                        :key="symbol.id"
                                        class="border-t"
                                    >
                                        <td
                                            class="px-3 py-2 font-medium"
                                            :title="symbol.fqn"
                                        >
                                            {{ symbol.name }}
                                        </td>
                                        <td class="px-3 py-2">
                                            <Badge variant="secondary">{{
                                                symbol.kind
                                            }}</Badge>
                                        </td>
                                        <td
                                            class="px-3 py-2 text-muted-foreground"
                                        >
                                            {{ symbol.namespace ?? '—' }}
                                        </td>
                                        <td
                                            class="px-3 py-2 text-muted-foreground"
                                        >
                                            {{ symbol.visibility ?? '—' }}
                                        </td>
                                    </tr>
                                    <tr v-if="run.symbols?.data.length === 0">
                                        <td
                                            colspan="4"
                                            class="px-3 py-6 text-center text-muted-foreground"
                                        >
                                            No symbols match your search.
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <div
                            v-if="run.symbols && run.symbols.lastPage > 1"
                            class="flex items-center justify-between text-sm"
                        >
                            <span class="text-muted-foreground">
                                Page {{ run.symbols.currentPage }} of
                                {{ run.symbols.lastPage }} ({{
                                    run.symbols.total
                                }}
                                symbols)
                            </span>
                            <div class="flex gap-2">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    :disabled="run.symbols.currentPage <= 1"
                                    @click="
                                        goToPage(run.symbols.currentPage - 1)
                                    "
                                >
                                    Previous
                                </Button>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    :disabled="
                                        run.symbols.currentPage >=
                                        run.symbols.lastPage
                                    "
                                    @click="
                                        goToPage(run.symbols.currentPage + 1)
                                    "
                                >
                                    Next
                                </Button>
                            </div>
                        </div>
                    </div>
                </Deferred>
            </section>

            <!-- Endpoints -->
            <section
                v-show="activeTab === 'endpoints'"
                data-test="tab-endpoints"
            >
                <div
                    v-if="run.endpoints.length === 0"
                    class="rounded-lg border border-dashed p-8 text-center text-sm text-muted-foreground"
                >
                    No endpoints were discovered for this run.
                </div>
                <div v-else class="overflow-x-auto rounded-lg border">
                    <table class="w-full text-sm">
                        <thead
                            class="bg-muted/50 text-left text-xs text-muted-foreground"
                        >
                            <tr>
                                <th class="px-3 py-2">Method</th>
                                <th class="px-3 py-2">URI</th>
                                <th class="px-3 py-2">Handler</th>
                                <th class="px-3 py-2">Middleware</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="(endpoint, index) in run.endpoints"
                                :key="`${endpoint.httpMethod}-${endpoint.uri}-${index}`"
                                class="border-t"
                            >
                                <td class="px-3 py-2">
                                    <Badge variant="outline">{{
                                        endpoint.httpMethod
                                    }}</Badge>
                                </td>
                                <td class="px-3 py-2 font-mono text-xs">
                                    {{ endpoint.uri }}
                                </td>
                                <td
                                    class="px-3 py-2 text-muted-foreground"
                                    :title="endpoint.handler?.fqn"
                                >
                                    {{ endpoint.handler?.name ?? 'Closure' }}
                                </td>
                                <td class="px-3 py-2">
                                    <span
                                        v-if="endpoint.middleware.length === 0"
                                        class="text-muted-foreground"
                                        >—</span
                                    >
                                    <span v-else class="flex flex-wrap gap-1">
                                        <Badge
                                            v-for="mw in endpoint.middleware"
                                            :key="mw"
                                            variant="secondary"
                                        >
                                            {{ mw }}
                                        </Badge>
                                    </span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- Models -->
            <section
                v-show="activeTab === 'models'"
                class="flex flex-col gap-3"
                data-test="tab-models"
            >
                <div
                    v-if="run.models.length === 0"
                    class="rounded-lg border border-dashed p-8 text-center text-sm text-muted-foreground"
                >
                    No models were discovered for this run.
                </div>
                <Card v-for="model in run.models" :key="model.fqn" v-else>
                    <CardHeader>
                        <CardTitle class="text-base" :title="model.fqn">{{
                            model.name
                        }}</CardTitle>
                    </CardHeader>
                    <CardContent class="flex flex-col gap-3 text-sm">
                        <div>
                            <p
                                class="text-xs font-medium text-muted-foreground"
                            >
                                Attributes
                            </p>
                            <div class="mt-1 flex flex-wrap gap-1">
                                <Badge
                                    v-for="attribute in model.attributes"
                                    :key="attribute"
                                    variant="secondary"
                                >
                                    {{ attribute }}
                                </Badge>
                                <span
                                    v-if="model.attributes.length === 0"
                                    class="text-muted-foreground"
                                    >None</span
                                >
                            </div>
                        </div>
                        <div v-if="model.relationships.length > 0">
                            <p
                                class="text-xs font-medium text-muted-foreground"
                            >
                                Relationships
                            </p>
                            <ul class="mt-1 flex flex-col gap-1">
                                <li
                                    v-for="rel in model.relationships"
                                    :key="rel.name ?? rel.related"
                                    class="text-muted-foreground"
                                >
                                    <span class="font-medium text-foreground">{{
                                        rel.name ?? '—'
                                    }}</span>
                                    · {{ rel.type ?? '—' }} →
                                    {{ rel.related ?? '—' }}
                                </li>
                            </ul>
                        </div>
                    </CardContent>
                </Card>
            </section>

            <!-- Diagrams (deferred) -->
            <section v-show="activeTab === 'diagrams'" data-test="tab-diagrams">
                <Deferred data="run.diagrams">
                    <template #fallback>
                        <div class="flex flex-col gap-3">
                            <div class="flex gap-2">
                                <Skeleton
                                    v-for="n in 4"
                                    :key="n"
                                    class="h-9 w-28"
                                />
                            </div>
                            <Skeleton class="h-[28rem] w-full" />
                        </div>
                    </template>

                    <DiagramViewer :diagrams="run.diagrams ?? []" />
                </Deferred>
            </section>

            <!-- Changes -->
            <section v-show="activeTab === 'changes'" data-test="tab-changes">
                <Card>
                    <CardContent class="flex flex-col gap-4 py-6">
                        <div class="flex items-center gap-2">
                            <GitCompare class="size-5 text-muted-foreground" />
                            <p class="font-medium">Compare with another run</p>
                        </div>

                        <p
                            v-if="run.previousRunId === null"
                            class="text-sm text-muted-foreground"
                        >
                            There is no earlier complete run of this repository
                            to compare against yet. Rerun the analysis later to
                            see what changed.
                        </p>

                        <div v-else class="flex flex-col gap-3">
                            <p class="text-sm text-muted-foreground">
                                See what changed since the previous complete
                                run, or pick any two runs to compare.
                            </p>
                            <div>
                                <Link
                                    :href="
                                        comparison(run.id, {
                                            query: {
                                                base: run.previousRunId,
                                                head: run.id,
                                            },
                                        }).url
                                    "
                                    data-test="open-comparison"
                                >
                                    <Button
                                        variant="default"
                                        size="sm"
                                        as="span"
                                    >
                                        <GitCompare class="size-4" />
                                        View comparison
                                    </Button>
                                </Link>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </section>
        </div>

        <!-- Report hint when complete but no report (should not normally happen). -->
        <p
            v-if="isComplete && !run.report.available"
            class="flex items-center gap-2 text-sm text-muted-foreground"
        >
            <FileText class="size-4" />
            No onboarding report is available for this run.
        </p>
    </div>
</template>
