<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { confirm } from '@/composables/useConfirm';
import { Plus } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { create, destroy, edit, index } from '@/routes/admin/categories';

type CategoryRow = {
    id: number;
    name: string;
    color: string;
    sort_order: number;
    is_active: boolean;
};

defineProps<{
    categories: CategoryRow[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Categories', href: index() }],
    },
});

async function remove(category: CategoryRow): Promise<void> {
    if (
        await confirm({
            title: `Delete "${category.name}"?`,
            message:
                'This cannot be undone. To keep its history, deactivate it instead.',
            confirmText: 'Delete',
            danger: true,
        })
    ) {
        router.delete(destroy(category.id), { preserveScroll: true });
    }
}
</script>

<template>
    <Head title="Categories" />

    <div class="flex flex-1 flex-col gap-6 p-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading
                title="Categories"
                description="Schedule categories and their colors on the TV board"
            />
            <Button as-child>
                <Link :href="create()"><Plus /> New category</Link>
            </Button>
        </div>

        <div class="overflow-x-auto rounded-xl border">
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-left text-muted-foreground">
                    <tr>
                        <th class="px-4 py-3 font-medium">Name</th>
                        <th class="px-4 py-3 font-medium">Status</th>
                        <th class="px-4 py-3 font-medium">Order</th>
                        <th class="px-4 py-3">
                            <span class="sr-only">Actions</span>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="category in categories"
                        :key="category.id"
                        class="border-t"
                        :class="{
                            'text-muted-foreground': !category.is_active,
                        }"
                    >
                        <td class="px-4 py-3 font-medium">
                            <span class="flex items-center gap-3">
                                <span
                                    class="size-4 shrink-0 rounded-full border"
                                    :style="{ backgroundColor: category.color }"
                                    aria-hidden="true"
                                />
                                {{ category.name }}
                            </span>
                        </td>
                        <td class="px-4 py-3">
                            <StatusBadge :active="category.is_active" />
                        </td>
                        <td class="px-4 py-3">{{ category.sort_order }}</td>
                        <td class="px-4 py-3">
                            <div class="flex justify-end gap-2">
                                <Button variant="outline" size="sm" as-child>
                                    <Link :href="edit(category.id)">Edit</Link>
                                </Button>
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    class="text-destructive"
                                    @click="remove(category)"
                                >
                                    Delete
                                </Button>
                            </div>
                        </td>
                    </tr>
                    <tr v-if="categories.length === 0">
                        <td
                            colspan="4"
                            class="px-4 py-8 text-center text-muted-foreground"
                        >
                            No categories yet.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
