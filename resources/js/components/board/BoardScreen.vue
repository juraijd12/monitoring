<script setup lang="ts">
import type { BoardContent } from '@/types/board';

/**
 * The TV screen, drawn at 16:9. Sizes are in container units (cqw), so the
 * editor preview is an exact scaled copy of what the television shows.
 * With `editable`, every text on it can be typed into directly.
 */
defineProps<{ editable?: boolean }>();

const content = defineModel<BoardContent>({ required: true });
</script>

<template>
    <!-- The outer box is the size reference for the cqw units inside. -->
    <div class="frame">
        <div class="screen">
            <div v-if="editable" class="title">
                <input
                    v-model="content.title"
                    class="field"
                    maxlength="150"
                    placeholder="Title"
                    aria-label="Title"
                />
            </div>
            <div v-else-if="content.title" class="title">
                {{ content.title }}
            </div>

            <div v-if="content.columns.length > 0" class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th v-for="(_, c) in content.columns" :key="c">
                                <input
                                    v-if="editable"
                                    v-model="content.columns[c]"
                                    class="field"
                                    maxlength="60"
                                    :aria-label="`Column ${c + 1} header`"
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
                                :class="{ label: c === 0 }"
                            >
                                <textarea
                                    v-if="editable"
                                    v-model="row[c]"
                                    class="field"
                                    rows="1"
                                    maxlength="200"
                                    :aria-label="`Row ${r + 1}, column ${c + 1}`"
                                />
                                <template v-else>{{ row[c] }}</template>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- No table: the notice is the whole screen. -->
            <div v-if="content.columns.length === 0" class="big-notice">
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
            <div v-else-if="editable || content.notice" class="notice">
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
        </div>
    </div>
</template>

<style scoped>
.frame {
    container-type: inline-size;
}
.screen {
    aspect-ratio: 16 / 9;
    width: 100%;
    overflow: hidden;
    display: flex;
    flex-direction: column;
    gap: 1.2cqw;
    padding: 2cqw;
    background: #0b0f14;
    color: #f3f4f6;
    font-size: 1.8cqw;
    line-height: 1.25;
}
.title {
    font-size: 3.2cqw;
    font-weight: 700;
}
.table-wrap {
    flex: 1;
    min-height: 0;
    overflow: hidden;
}
table {
    width: 100%;
    height: 100%;
    table-layout: fixed;
    border-collapse: collapse;
}
th,
td {
    border: 0.12cqw solid #374151;
    padding: 0.5cqw 0.7cqw;
    text-align: left;
    vertical-align: middle;
    white-space: pre-line;
    overflow-wrap: anywhere;
}
th {
    background: #1e3a5f;
    color: #dbeafe;
    font-weight: 700;
}
td.label {
    font-weight: 700;
    color: #e5e7eb;
}
.notice {
    background: #3a2a05;
    color: #fde68a;
    padding: 0.6cqw 1cqw;
    border-radius: 0.4cqw;
}
.big-notice {
    flex: 1;
    display: flex;
    align-items: center;
    justify-content: center;
    text-align: center;
    font-size: 4.5cqw;
    font-weight: 600;
    white-space: pre-line;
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
    box-shadow: 0 0 0 0.15cqw #3b82f6;
}
.field::placeholder {
    color: rgb(255 255 255 / 0.3);
}
.big-notice .field {
    height: 100%;
    display: flex;
}
</style>
