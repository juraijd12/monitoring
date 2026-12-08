<script setup lang="ts">
import '../../../css/board-screen.css';
import type { BoardContent } from '@/types/board';

/**
 * The TV screen at 16:9, using the same stylesheet as the TV page, so the
 * editor preview is an exact scaled copy of what the television shows.
 * With `editable`, every text on it can be typed into directly.
 */
defineProps<{ editable?: boolean }>();

const content = defineModel<BoardContent>({ required: true });
</script>

<template>
    <!-- The frame is the size reference (cqw) for everything inside. -->
    <div class="frame">
        <div class="bs-screen">
            <div v-if="editable" class="bs-title">
                <input
                    v-model="content.title"
                    class="field"
                    maxlength="150"
                    placeholder="Title"
                    aria-label="Title"
                />
            </div>
            <div v-else-if="content.title" class="bs-title">
                {{ content.title }}
            </div>

            <div v-if="content.columns.length > 0" class="bs-table-wrap">
                <table class="bs-table">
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
                                :class="{ 'bs-label': c === 0 }"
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
            <div v-else-if="editable || content.notice" class="bs-notice">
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
    box-shadow: 0 0 0 0.15cqw #3b82f6;
}
.field::placeholder {
    color: rgb(255 255 255 / 0.3);
}
.bs-big-notice .field {
    height: 100%;
    display: flex;
}
</style>
