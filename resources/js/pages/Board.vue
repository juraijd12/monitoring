<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    ArrowLeftRight,
    Columns3,
    Rows3,
    Save,
    Send,
    Trash2,
    X,
} from '@lucide/vue';
import { computed, watch } from 'vue';
import BoardScreen from '@/components/board/BoardScreen.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { dashboard } from '@/routes';
import {
    destroy as destroyTemplate,
    store as storeTemplate,
} from '@/routes/admin/templates';
import { publish, update } from '@/routes/boards';
import { MAX_COLUMNS, MAX_ROWS } from '@/types/board';
import type { BoardContent, BoardTemplate } from '@/types/board';

type Option = { id: number; name: string };

const props = defineProps<{
    locations: Option[];
    location: Option | null;
    board: {
        draft: BoardContent;
        published: BoardContent | null;
        published_at: string | null;
    } | null;
    templates: BoardTemplate[];
    canManageTemplates: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Board', href: dashboard() }],
    },
});

const clone = (content: BoardContent): BoardContent =>
    JSON.parse(JSON.stringify(content));
const same = (a: BoardContent | null, b: BoardContent | null): boolean =>
    JSON.stringify(a) === JSON.stringify(b);

const blank: BoardContent = { title: '', columns: [], rows: [], notice: '' };

const form = useForm({ content: clone(props.board?.draft ?? blank) });

// Another location's board (or a changed draft) arrived: start from it.
// Reloads that leave the draft alone (e.g. saving a template) keep your edits.
watch(
    () => `${props.location?.id}:${JSON.stringify(props.board?.draft)}`,
    () => {
        form.content = clone(props.board?.draft ?? blank);
        form.clearErrors();
    },
);

const status = computed(() => {
    if (!props.board) {
        return null;
    }

    if (!same(form.content, props.board.draft)) {
        return { text: 'Unsaved changes', tone: 'text-amber-600' };
    }

    if (!props.board.published) {
        return { text: 'Not on screen yet', tone: 'text-amber-600' };
    }

    if (!same(props.board.draft, props.board.published)) {
        return {
            text: 'Draft saved, not on screen yet',
            tone: 'text-amber-600',
        };
    }

    return { text: 'Live on screen', tone: 'text-green-600' };
});

const firstError = computed(() => Object.values(form.errors)[0]);

function switchLocation(id: number): void {
    if (
        props.board &&
        !same(form.content, props.board.draft) &&
        !confirm('Discard your unsaved changes?')
    ) {
        return;
    }

    router.get(dashboard.url(), { location: id });
}

function save(): void {
    form.submit(update(props.location!.id), { preserveScroll: true });
}

function publishToScreen(): void {
    if (confirm(`Show this on the ${props.location!.name} screens now?`)) {
        form.submit(publish(props.location!.id), { preserveScroll: true });
    }
}

/* ---------- Templates ---------- */

function useTemplate(template: BoardTemplate): void {
    if (confirm(`Replace the board with the "${template.name}" template?`)) {
        form.content = clone(template.content);
    }
}

function saveAsTemplate(): void {
    const name = prompt('Template name')?.trim();

    if (name) {
        router.post(
            storeTemplate(),
            { name, content: form.content },
            {
                preserveScroll: true,
                preserveState: true,
                onError: (errors) => alert(Object.values(errors)[0]),
            },
        );
    }
}

function deleteTemplate(template: BoardTemplate): void {
    if (template.id && confirm(`Delete the "${template.name}" template?`)) {
        router.delete(destroyTemplate(template.id), {
            preserveScroll: true,
            preserveState: true,
        });
    }
}

/* ---------- Layout ---------- */

const c = computed(() => form.content);

function addRow(): void {
    c.value.rows.push(c.value.columns.map(() => ''));
}

function removeRow(): void {
    if (rowHasText(c.value.rows.length - 1)) {
        if (!confirm('The last row has text. Remove it?')) {
            return;
        }
    }

    c.value.rows.pop();
}

function addColumn(): void {
    c.value.columns.push('');
    c.value.rows.forEach((row) => row.push(''));
}

function removeColumn(): void {
    const last = c.value.columns.length - 1;
    const hasText =
        c.value.columns[last] !== '' || c.value.rows.some((r) => r[last]);

    if (hasText && !confirm('The last column has text. Remove it?')) {
        return;
    }

    c.value.columns.pop();
    c.value.rows.forEach((row) => row.pop());
}

/** Rows become columns and columns become rows (header row included). */
function swap(): void {
    const grid = [c.value.columns, ...c.value.rows];
    const turned = c.value.columns.map((_, col) => grid.map((r) => r[col]));

    c.value.columns = turned[0] ?? [];
    c.value.rows = turned.slice(1);
}

function rowHasText(index: number): boolean {
    return (c.value.rows[index] ?? []).some((cell) => cell !== '');
}
</script>

<template>
    <Head title="Board" />

    <div class="flex flex-col gap-3 p-4">
        <p
            v-if="!location || !board"
            class="rounded-lg border p-6 text-center text-muted-foreground"
        >
            You have no active locations assigned. Ask an administrator for
            access.
        </p>

        <template v-else>
            <!-- Screen + save/publish -->
            <div class="flex flex-wrap items-center gap-2">
                <select
                    :value="location.id"
                    aria-label="Screen"
                    class="h-9 rounded-md border border-input bg-transparent px-3 text-sm font-medium dark:bg-input/30"
                    @change="
                        switchLocation(
                            Number(($event.target as HTMLSelectElement).value),
                        )
                    "
                >
                    <option v-for="l in locations" :key="l.id" :value="l.id">
                        {{ l.name }} screen
                    </option>
                </select>

                <span
                    v-if="status"
                    class="text-sm font-medium"
                    :class="status.tone"
                    >{{ status.text }}</span
                >

                <div class="ml-auto flex gap-2">
                    <Button
                        variant="outline"
                        :disabled="form.processing"
                        @click="save"
                    >
                        <Save /> Save draft
                    </Button>
                    <Button
                        :disabled="form.processing"
                        @click="publishToScreen"
                    >
                        <Spinner v-if="form.processing" />
                        <Send v-else /> Publish to screen
                    </Button>
                </div>
            </div>

            <!-- Templates -->
            <div class="flex flex-wrap items-center gap-1.5 text-sm">
                <span class="mr-1 text-muted-foreground">Templates:</span>
                <span
                    v-for="t in templates"
                    :key="t.key"
                    class="inline-flex items-center rounded-md border"
                >
                    <button
                        type="button"
                        class="px-2.5 py-1 hover:bg-accent"
                        @click="useTemplate(t)"
                    >
                        {{ t.name }}
                    </button>
                    <button
                        v-if="canManageTemplates && t.id"
                        type="button"
                        class="border-l px-1.5 py-1 text-muted-foreground hover:text-destructive"
                        :aria-label="`Delete template ${t.name}`"
                        @click="deleteTemplate(t)"
                    >
                        <X class="size-3.5" />
                    </button>
                </span>
                <Button
                    v-if="canManageTemplates"
                    variant="ghost"
                    size="sm"
                    @click="saveAsTemplate"
                >
                    <Save /> Save as template
                </Button>
            </div>

            <!-- Layout tools -->
            <div class="flex flex-wrap items-center gap-1.5">
                <template v-if="form.content.columns.length > 0">
                    <Button
                        variant="outline"
                        size="sm"
                        :disabled="form.content.rows.length >= MAX_ROWS"
                        @click="addRow"
                    >
                        <Rows3 /> + Row
                    </Button>
                    <Button
                        variant="outline"
                        size="sm"
                        :disabled="form.content.rows.length === 0"
                        @click="removeRow"
                    >
                        − Row
                    </Button>
                    <Button
                        variant="outline"
                        size="sm"
                        :disabled="form.content.columns.length >= MAX_COLUMNS"
                        @click="addColumn"
                    >
                        <Columns3 /> + Column
                    </Button>
                    <Button
                        variant="outline"
                        size="sm"
                        :disabled="form.content.columns.length <= 1"
                        @click="removeColumn"
                    >
                        − Column
                    </Button>
                    <Button
                        variant="outline"
                        size="sm"
                        :disabled="form.content.rows.length + 1 > MAX_COLUMNS"
                        @click="swap"
                    >
                        <ArrowLeftRight /> Swap rows / columns
                    </Button>
                </template>
                <Button v-else variant="outline" size="sm" @click="addColumn">
                    <Columns3 /> Add a table
                </Button>
                <Button
                    variant="ghost"
                    size="sm"
                    class="ml-auto text-muted-foreground"
                    @click="board.draft && (form.content = clone(board.draft))"
                >
                    <Trash2 /> Discard changes
                </Button>
            </div>

            <p v-if="firstError" class="text-sm text-destructive">
                {{ firstError }}
            </p>

            <!-- What you type here is exactly what the TV shows. -->
            <div class="overflow-hidden rounded-lg border-4 border-neutral-800">
                <BoardScreen v-model="form.content" editable />
            </div>

            <div v-if="board.published" class="mt-2 max-w-sm">
                <p class="mb-1 text-xs text-muted-foreground">
                    On screen now (published
                    {{ new Date(board.published_at!).toLocaleString() }})
                </p>
                <div
                    class="pointer-events-none overflow-hidden rounded border-2 border-neutral-800"
                >
                    <BoardScreen :model-value="board.published" />
                </div>
            </div>
        </template>
    </div>
</template>
