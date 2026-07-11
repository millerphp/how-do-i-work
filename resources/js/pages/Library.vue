<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { ArrowRight, FolderGit2, Plus } from '@lucide/vue';
import { computed } from 'vue';
import RepositoryController from '@/actions/App/Http/Controllers/RepositoryController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { library } from '@/routes';
import { show as showRun } from '@/routes/runs';

interface LatestRun {
    id: number;
    ref: string;
    status: string;
    finishedAt: string | null;
    error: string | null;
}

interface RepositorySummary {
    id: number;
    url: string;
    name: string;
    defaultRef: string;
    lastAccessedAt: string | null;
    latestRun: LatestRun | null;
}

const props = defineProps<{
    repositories: RepositorySummary[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Repository Library',
                href: library(),
            },
        ],
    },
});

const hasRepositories = computed(() => props.repositories.length > 0);

const IN_PROGRESS = ['queued', 'reading', 'mapping', 'diagramming'];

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

function isInProgress(status: string): boolean {
    return IN_PROGRESS.includes(status);
}

function formatTimestamp(value: string | null): string | null {
    if (!value) {
        return null;
    }

    return new Date(value).toLocaleString(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short',
    });
}
</script>

<template>
    <Head title="Repository Library" />

    <div class="flex h-full flex-1 flex-col gap-6 p-4">
        <Heading
            title="Repository Library"
            description="Submit a public GitHub PHP repository to analyze, then revisit any codebase you've mapped."
        />

        <Card>
            <CardHeader>
                <CardTitle>Analyze a repository</CardTitle>
                <CardDescription>
                    Paste a public GitHub URL. Leave the ref blank to use the
                    default branch.
                </CardDescription>
            </CardHeader>
            <CardContent>
                <Form
                    v-bind="RepositoryController.store.form()"
                    :reset-on-success="['url', 'ref']"
                    v-slot="{ errors, processing }"
                    class="flex flex-col gap-4 sm:flex-row sm:items-start"
                >
                    <div class="grid flex-1 gap-2">
                        <Label for="url">Repository URL</Label>
                        <Input
                            id="url"
                            name="url"
                            type="url"
                            required
                            autofocus
                            placeholder="https://github.com/owner/repo"
                        />
                        <InputError :message="errors.url" />
                    </div>

                    <div class="grid gap-2 sm:w-48">
                        <Label for="ref">Ref (optional)</Label>
                        <Input
                            id="ref"
                            name="ref"
                            type="text"
                            placeholder="main"
                        />
                        <InputError :message="errors.ref" />
                    </div>

                    <div class="grid gap-2 sm:pt-6">
                        <Button
                            type="submit"
                            :disabled="processing"
                            data-test="submit-repository-button"
                        >
                            <Plus class="size-4" />
                            Analyze
                        </Button>
                    </div>
                </Form>
            </CardContent>
        </Card>

        <section
            v-if="hasRepositories"
            class="flex flex-col gap-3"
            data-test="repository-list"
        >
            <Card
                v-for="repository in repositories"
                :key="repository.id"
                data-test="repository-row"
            >
                <CardContent
                    class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
                >
                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <FolderGit2
                                class="size-4 shrink-0 text-muted-foreground"
                            />
                            <p class="truncate font-medium">
                                {{ repository.name }}
                            </p>
                        </div>
                        <Link
                            :href="repository.url"
                            class="mt-1 block truncate text-sm text-muted-foreground hover:underline"
                        >
                            {{ repository.url }}
                        </Link>
                        <p class="mt-1 text-xs text-muted-foreground">
                            Ref:
                            {{
                                repository.latestRun?.ref ??
                                repository.defaultRef
                            }}
                        </p>
                    </div>

                    <div class="flex flex-col items-start gap-1 sm:items-end">
                        <Badge
                            v-if="repository.latestRun"
                            :variant="
                                statusVariant(repository.latestRun.status)
                            "
                        >
                            {{ statusLabel(repository.latestRun.status) }}
                        </Badge>
                        <Badge v-else variant="outline">No runs yet</Badge>

                        <p
                            v-if="
                                repository.latestRun &&
                                isInProgress(repository.latestRun.status)
                            "
                            class="text-xs text-muted-foreground"
                        >
                            In progress&hellip;
                        </p>
                        <p
                            v-else-if="
                                repository.latestRun &&
                                formatTimestamp(repository.latestRun.finishedAt)
                            "
                            class="text-xs text-muted-foreground"
                        >
                            Finished
                            {{
                                formatTimestamp(repository.latestRun.finishedAt)
                            }}
                        </p>

                        <p
                            v-if="repository.latestRun?.error"
                            class="max-w-xs truncate text-xs text-destructive"
                            :title="repository.latestRun.error"
                        >
                            {{ repository.latestRun.error }}
                        </p>

                        <Link
                            v-if="repository.latestRun"
                            :href="showRun(repository.latestRun.id).url"
                            class="mt-1"
                            data-test="view-run-link"
                        >
                            <Button variant="outline" size="sm" as="span">
                                View analysis
                                <ArrowRight class="size-4" />
                            </Button>
                        </Link>
                    </div>
                </CardContent>
            </Card>
        </section>

        <Card v-else class="border-dashed" data-test="repository-empty-state">
            <CardContent
                class="flex flex-col items-center gap-2 py-12 text-center"
            >
                <FolderGit2 class="size-8 text-muted-foreground" />
                <p class="font-medium">No repositories yet</p>
                <p class="max-w-md text-sm text-muted-foreground">
                    Add your first public GitHub repository above to build an
                    onboarding map of how it works.
                </p>
            </CardContent>
        </Card>
    </div>
</template>
