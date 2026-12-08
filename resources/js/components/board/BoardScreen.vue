<script setup lang="ts">
import '../../../css/board-screen.css';
import { computed } from 'vue';
import { useClock } from '@/composables/useClock';
import { namesWeekday, tint } from '@/lib/board';
import type { BoardCategory, BoardContent, CellRef } from '@/types/board';

/**
 * The TV screen at 16:9, using the same stylesheet and markup as the TV
 * page, so the editor preview is an exact scaled copy of what the
 * television shows. With `editable`, every text on it can be typed into.
 */
const props = defineProps<{
    categories: BoardCategory[];
    timezone: string;
    /** 'light' (white whiteboard) or 'dark'; set per location. */
    theme?: string;
    editable?: boolean;
    selected?: CellRef | null;
}>();

const emit = defineEmits<{ select: [cell: CellRef] }>();

const content = defineModel<BoardContent>({ required: true });

const { time, date, weekday } = useClock(props.timezone);

const categoryById = computed(
    () => new Map(props.categories.map((c) => [c.id, c])),
);

// Today's row (labelled in the first column) and column (in the header).
const todayRows = computed(
    () =>
        new Set(
            content.value.rows.flatMap((row, r) =>
                namesWeekday(row[0] ?? '', weekday.value) ? [r] : [],
            ),
        ),
);
const todayCols = computed(
    () =>
        new Set(
            content.value.columns.flatMap((header, c) =>
                namesWeekday(header, weekday.value) ? [c] : [],
            ),
        ),
);

function markStyle(r: number, c: number): Record<string, string> {
    const category = categoryById.value.get(content.value.marks[r]?.[c] ?? 0);

    return category ? { background: tint(category.color) } : {};
}

// Categories used on this board, in the categories' own order.
const legend = computed(() => {
    const used = new Set(content.value.marks.flat());

    return props.categories.filter((c) => used.has(c.id));
});

function isSelected(row: number, col: number): boolean {
    return props.selected?.row === row && props.selected?.col === col;
}
</script>

<template>
    <!-- The frame is the size reference (cqw) for everything inside. -->
    <div class="frame">
        <div class="bs-screen" :class="{ 'bs-light': theme !== 'dark' }">
            <div class="bs-header">
                <!-- Company branding is fixed on every screen. -->
                <div class="bs-brand">
                    <img class="bs-logo" src="/brand/aiyu-logo.png" alt="" />
                    <div class="bs-company">AIYU<span>BUILDERS</span></div>
                </div>
                <div class="bs-title">
                    <input
                        v-if="editable"
                        v-model="content.title"
                        class="field"
                        maxlength="150"
                        placeholder="Title"
                        aria-label="Title"
                    />
                    <template v-else>{{ content.title }}</template>
                </div>
                <div class="bs-clock">
                    <div class="bs-time">{{ time }}</div>
                    <div class="bs-date">{{ date }}</div>
                </div>
            </div>

            <div v-if="content.columns.length > 0" class="bs-table-wrap">
                <table class="bs-table">
                    <thead>
                        <tr>
                            <th
                                v-for="(_, c) in content.columns"
                                :key="c"
                                :class="{
                                    'bs-today': todayCols.has(c),
                                    selected: editable && isSelected(-1, c),
                                }"
                            >
                                <input
                                    v-if="editable"
                                    v-model="content.columns[c]"
                                    class="field"
                                    maxlength="60"
                                    :aria-label="`Column ${c + 1} header`"
                                    @focus="emit('select', { row: -1, col: c })"
                                />
                                <template v-else>{{
                                    content.columns[c]
                                }}</template>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(row, r) in content.rows" :key="r">
                            <td
                                v-for="(_, c) in row"
                                :key="c"
                                :class="{
                                    'bs-label': c === 0,
                                    'bs-today':
                                        todayRows.has(r) || todayCols.has(c),
                                    selected: editable && isSelected(r, c),
                                }"
                                :style="markStyle(r, c)"
                            >
                                <textarea
                                    v-if="editable"
                                    v-model="row[c]"
                                    class="field"
                                    rows="1"
                                    maxlength="200"
                                    :aria-label="`Row ${r + 1}, column ${c + 1}`"
                                    @focus="emit('select', { row: r, col: c })"
                                />
                                <template v-else>{{ row[c] }}</template>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- No table: the notice is the whole screen. -->
            <div v-if="content.columns.length === 0" class="bs-big-notice">
                <textarea
                    v-if="editable"
                    v-model="content.notice"
                    class="field"
                    maxlength="300"
                    placeholder="Announcement"
                    aria-label="Announcement"
                />
                <template v-else>{{ content.notice }}</template>
            </div>
            <div
                v-else-if="editable || content.notice || legend.length > 0"
                class="bs-footer"
            >
                <div v-if="editable || content.notice" class="bs-notice">
                    <input
                        v-if="editable"
                        v-model="content.notice"
                        class="field"
                        maxlength="300"
                        placeholder="Notice line (optional, hidden when empty)"
                        aria-label="Notice line"
                    />
                    <template v-else>{{ content.notice }}</template>
                </div>
                <div v-if="legend.length > 0" class="bs-legend">
                    <span v-for="c in legend" :key="c.id" class="bs-legend-item"
                        ><span
                            class="bs-swatch"
                            :style="{ background: c.color }"
                        />{{ c.name }}</span
                    >
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
.frame {
    container-type: inline-size;
}
.frame .bs-screen {
    font-size: 1cqw;
    height: auto;
    aspect-ratio: 16 / 9;
}
/* Editing: inputs look exactly like the text they replace. */
.field {
    display: block;
    width: 100%;
    background: transparent;
    color: inherit;
    font: inherit;
    text-align: inherit;
    border: 0;
    padding: 0;
    outline: none;
    resize: none;
    field-sizing: content;
}
.field:focus {
    background: rgb(59 130 246 / 0.18);
}
.field::placeholder {
    color: currentColor;
    opacity: 0.35;
}
.selected {
    outline: 0.2cqw solid #3b82f6;
    outline-offset: -0.2cqw;
}
.bs-big-notice .field {
    height: 100%;
    display: flex;
}
</style>
