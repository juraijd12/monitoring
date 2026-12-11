<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    ArrowLeftRight,
    Eraser,
    Save,
    Send,
    Trash2,
    Undo2,
    X,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import BoardScreen from '@/components/board/BoardScreen.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { toast } from 'vue-sonner';
import { ask, confirm } from '@/composables/useConfirm';
import { tint } from '@/lib/board';
import { dashboard } from '@/routes';
import {
    destroy as destroyTemplate,
    store as storeTemplate,
} from '@/routes/admin/templates';
import { publish, restore, update } from '@/routes/boards';
import { MAX_COLUMNS, MAX_ROWS } from '@/types/board';
import type {
    BoardCategory,
    BoardContent,
    BoardTemplate,
    CellRef,
} from '@/types/board';

type Option = { id: number; name: string };

const props = defineProps<{
    locations: Option[];
    location: (Option & { board_theme: string }) | null;
    board: {
        draft: BoardContent;
        published: BoardContent | null;
        published_at: string | null;
        published_by: string | null;
        previous: {
            published_at: string | null;
            published_by: string | null;
        } | null;
    } | null;
    categories: BoardCategory[];
    timezone: string;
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

const blank: BoardContent = {
    title: '',
    columns: [],
    rows: [],
    marks: [],
    notice: '',
};

const form = useForm({ content: clone(props.board?.draft ?? blank) });

/** The cell the toolbar acts on (row -1 = header). */
const selected = ref<CellRef | null>(null);

// Another location's board (or a changed draft) arrived: start from it.
// Reloads that leave the draft alone (e.g. saving a template) keep your edits.
watch(
    () => `${props.location?.id}:${JSON.stringify(props.board?.draft)}`,
    () => {
        form.content = clone(props.board?.draft ?? blank);
        form.clearErrors();
        selected.value = null;
    },
);

/* ---------- Status, save, publish, undo ---------- */

function when(iso: string | null): string {
    return iso
        ? new Date(iso).toLocaleString('en-US', {
              timeZone: props.timezone,
              month: 'short',
              day: 'numeric',
              hour: 'numeric',
              minute: '2-digit',
          })
        : '';
}

function byline(iso: string | null, who: string | null): string {
    return who ? `by ${who}, ${when(iso)}` : when(iso);
}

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

async function switchLocation(id: number): Promise<void> {
    if (
        props.board &&
        !same(form.content, props.board.draft) &&
        !(await confirm({
            title: 'Discard your unsaved changes?',
            message: 'Your edits to this board will be lost.',
            confirmText: 'Discard',
            cancelText: 'Keep editing',
            danger: true,
        }))
    ) {
        return;
    }

    router.get(dashboard.url(), { location: id });
}

function save(): void {
    form.submit(update(props.location!.id), { preserveScroll: true });
}

async function publishToScreen(): Promise<void> {
    if (
        await confirm({
            title: `Publish to ${props.location!.name} screens?`,
            message: 'The TVs will show this within 30 seconds.',
            confirmText: 'Publish',
        })
    ) {
        form.submit(publish(props.location!.id), { preserveScroll: true });
    }
}

async function undoPublish(): Promise<void> {
    const previous = props.board?.previous;

    if (
        previous &&
        (await confirm({
            title: 'Undo the last publish?',
            message:
                `Puts back the version published ${byline(previous.published_at, previous.published_by)}. ` +
                'It replaces what is on screen and your draft.',
            confirmText: 'Undo publish',
            danger: true,
        }))
    ) {
        router.post(restore(props.location!.id), {}, { preserveScroll: true });
    }
}

/* ---------- Templates ---------- */

async function useTemplate(template: BoardTemplate): Promise<void> {
    if (
        await confirm({
            title: `Use the "${template.name}" template?`,
            message:
                'It replaces everything on this board. Nothing changes on the TVs until you publish.',
            confirmText: 'Use template',
            danger: true,
        })
    ) {
        form.content = clone(template.content);
        selected.value = null;
    }
}

async function saveAsTemplate(): Promise<void> {
    const name = await ask({
        title: 'Save as template',
        message:
            'Saves this board layout so anyone can start from it later. It does not change the TVs.',
        label: 'Template name',
        placeholder: 'e.g. Warehouse weekly trucks',
        maxlength: 100,
        confirmText: 'Save template',
    });

    if (name) {
        router.post(
            storeTemplate(),
            { name, content: form.content },
            {
                preserveScroll: true,
                preserveState: true,
                onError: (errors) =>
                    toast.error(
                        Object.values(errors)[0] ?? 'Template not saved.',
                    ),
            },
        );
    }
}

async function deleteTemplate(template: BoardTemplate): Promise<void> {
    if (
        template.id &&
        (await confirm({
            title: `Delete the "${template.name}" template?`,
            message: 'Boards already using it are not affected.',
            confirmText: 'Delete',
            danger: true,
        }))
    ) {
        router.delete(destroyTemplate(template.id), {
            preserveScroll: true,
            preserveState: true,
        });
    }
}

/* ---------- Layout: rows and columns at the selected cell ---------- */

const c = computed(() => form.content);
const bodyRow = computed(() =>
    selected.value && selected.value.row >= 0 ? selected.value.row : null,
);

function insertRow(at: number): void {
    c.value.rows.splice(
        at,
        0,
        c.value.columns.map(() => ''),
    );
    c.value.marks.splice(
        at,
        0,
        c.value.columns.map(() => null),
    );

    if (selected.value && selected.value.row >= at) {
        selected.value = { ...selected.value, row: selected.value.row + 1 };
    }
}

async function deleteRow(at: number): Promise<void> {
    if (
        c.value.rows[at]?.some((cell) => cell !== '') &&
        !(await confirm({
            title: 'Delete this row?',
            message: 'It has text in it.',
            confirmText: 'Delete row',
            danger: true,
        }))
    ) {
        return;
    }

    c.value.rows.splice(at, 1);
    c.value.marks.splice(at, 1);
    selected.value = null;
}

function insertColumn(at: number): void {
    c.value.columns.splice(at, 0, '');
    c.value.rows.forEach((row) => row.splice(at, 0, ''));
    c.value.marks.forEach((row) => row.splice(at, 0, null));

    if (selected.value && selected.value.col >= at) {
        selected.value = { ...selected.value, col: selected.value.col + 1 };
    }
}

async function deleteColumn(at: number): Promise<void> {
    const hasText =
        c.value.columns[at] !== '' || c.value.rows.some((row) => row[at]);

    if (
        hasText &&
        !(await confirm({
            title: 'Delete this column?',
            message: 'It has text in it.',
            confirmText: 'Delete column',
            danger: true,
        }))
    ) {
        return;
    }

    c.value.columns.splice(at, 1);
    c.value.rows.forEach((row) => row.splice(at, 1));
    c.value.marks.forEach((row) => row.splice(at, 1));
    selected.value = null;
}

/** Rows become columns and columns become rows (header row included). */
function swap(): void {
    const transpose = <T>(grid: T[][]): T[][] =>
        (grid[0] ?? []).map((_, col) => grid.map((row) => row[col]!));

    const text = transpose([c.value.columns, ...c.value.rows]);
    const marks = transpose([
        c.value.columns.map(() => null),
        ...c.value.marks,
    ]);

    c.value.columns = text[0] ?? [];
    c.value.rows = text.slice(1);
    c.value.marks = marks.slice(1);
    selected.value = null;
}

/** Empties every cell and color, keeping the layout, headers and labels. */
async function clearForNewWeek(): Promise<void> {
    if (
        await confirm({
            title: 'Clear for a new week?',
            message:
                'Empties every cell and color. Headers, row labels, title and notice stay.',
            confirmText: 'Clear cells',
            danger: true,
        })
    ) {
        c.value.rows = c.value.rows.map((row) =>
            row.map((cell, col) => (col === 0 ? cell : '')),
        );
        c.value.marks = c.value.marks.map((row) => row.map(() => null));
    }
}

/* ---------- Cell colors ---------- */

const activeCategories = computed(() =>
    props.categories.filter((cat) => cat.is_active),
);

function colorCell(categoryId: number | null): void {
    if (bodyRow.value === null || !selected.value) {
        return;
    }

    c.value.marks[bodyRow.value]![selected.value.col] = categoryId;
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
            <!-- Screen, status, save/publish/undo -->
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

                <div v-if="status" class="text-sm leading-tight">
                    <div class="font-medium" :class="status.tone">
                        {{ status.text }}
                    </div>
                    <div
                        v-if="board.published_at"
                        class="text-xs text-muted-foreground"
                    >
                        Published
                        {{ byline(board.published_at, board.published_by) }}
                    </div>
                </div>

                <div class="ml-auto flex flex-wrap gap-2">
                    <Button
                        v-if="board.previous"
                        variant="ghost"
                        :disabled="form.processing"
                        @click="undoPublish"
                    >
                        <Undo2 /> Undo publish
                    </Button>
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

            <!-- Layout tools, acting on the selected cell -->
            <div
                v-if="form.content.columns.length > 0"
                class="flex flex-wrap items-center gap-1.5"
            >
                <Button
                    variant="outline"
                    size="sm"
                    :disabled="
                        bodyRow === null || form.content.rows.length >= MAX_ROWS
                    "
                    @click="insertRow(bodyRow!)"
                >
                    + Row above
                </Button>
                <Button
                    variant="outline"
                    size="sm"
                    :disabled="form.content.rows.length >= MAX_ROWS"
                    @click="
                        insertRow(
                            bodyRow === null
                                ? form.content.rows.length
                                : bodyRow + 1,
                        )
                    "
                >
                    + Row below
                </Button>
                <Button
                    variant="outline"
                    size="sm"
                    :disabled="bodyRow === null"
                    @click="deleteRow(bodyRow!)"
                >
                    Delete row
                </Button>
                <span class="mx-1 h-5 border-l" />
                <Button
                    variant="outline"
                    size="sm"
                    :disabled="
                        !selected || form.content.columns.length >= MAX_COLUMNS
                    "
                    @click="insertColumn(selected!.col)"
                >
                    + Column left
                </Button>
                <Button
                    variant="outline"
                    size="sm"
                    :disabled="form.content.columns.length >= MAX_COLUMNS"
                    @click="
                        insertColumn(
                            selected
                                ? selected.col + 1
                                : form.content.columns.length,
                        )
                    "
                >
                    + Column right
                </Button>
                <Button
                    variant="outline"
                    size="sm"
                    :disabled="!selected || form.content.columns.length <= 1"
                    @click="deleteColumn(selected!.col)"
                >
                    Delete column
                </Button>
                <span class="mx-1 h-5 border-l" />
                <Button
                    variant="outline"
                    size="sm"
                    :disabled="form.content.rows.length + 1 > MAX_COLUMNS"
                    @click="swap"
                >
                    <ArrowLeftRight /> Swap rows / columns
                </Button>
                <Button variant="outline" size="sm" @click="clearForNewWeek">
                    <Eraser /> Clear for new week
                </Button>
            </div>
            <div v-else class="flex flex-wrap items-center gap-1.5">
                <Button variant="outline" size="sm" @click="insertColumn(0)">
                    + Add a table
                </Button>
            </div>

            <!-- Cell colors -->
            <div
                v-if="form.content.columns.length > 0"
                class="flex flex-wrap items-center gap-1.5 text-sm"
            >
                <span class="mr-1 text-muted-foreground">Cell color:</span>
                <template v-if="bodyRow !== null">
                    <button
                        type="button"
                        class="rounded-md border px-2.5 py-1 hover:bg-accent"
                        @click="colorCell(null)"
                    >
                        None
                    </button>
                    <button
                        v-for="cat in activeCategories"
                        :key="cat.id"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-md border px-2.5 py-1 hover:bg-accent"
                        :style="{ background: tint(cat.color, 0.25) }"
                        @click="colorCell(cat.id)"
                    >
                        <span
                            class="size-3 rounded-sm"
                            :style="{ background: cat.color }"
                        />
                        {{ cat.name }}
                    </button>
                    <span
                        v-if="activeCategories.length === 0"
                        class="text-muted-foreground"
                    >
                        No colors yet. An administrator can add them on the
                        Categories page.
                    </span>
                </template>
                <span v-else class="text-muted-foreground">
                    Click a cell first. Rows and columns are also added next to
                    the cell you click.
                </span>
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
                <BoardScreen
                    v-model="form.content"
                    :categories="categories"
                    :timezone="timezone"
                    :theme="location.board_theme"
                    :selected="selected"
                    editable
                    @select="selected = $event"
                />
            </div>

            <div v-if="board.published" class="mt-2 max-w-sm">
                <p class="mb-1 text-xs text-muted-foreground">
                    On screen now (published
                    {{ byline(board.published_at, board.published_by) }})
                </p>
                <div
                    class="pointer-events-none overflow-hidden rounded border-2 border-neutral-800"
                >
                    <BoardScreen
                        :model-value="board.published"
                        :categories="categories"
                        :timezone="timezone"
                        :theme="location.board_theme"
                    />
                </div>
            </div>
        </template>
    </div>
</template>
