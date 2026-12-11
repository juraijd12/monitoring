<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { confirm } from '@/composables/useConfirm';
import { Plus } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { create, destroy, edit, index } from '@/routes/admin/locations';

type LocationRow = {
    id: number;
    name: string;
    is_active: boolean;
    sort_order: number;
    users_count: number;
};

defineProps<{
    locations: LocationRow[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Locations', href: index() }],
    },
});

async function remove(location: LocationRow): Promise<void> {
    if (
        await confirm({
            title: `Delete "${location.name}"?`,
            message:
                'This cannot be undone. To keep its history, deactivate it instead.',
            confirmText: 'Delete',
            danger: true,
        })
    ) {
        router.delete(destroy(location.id), { preserveScroll: true });
    }
}
</script>

<template>
    <Head title="Locations" />

    <div class="flex flex-1 flex-col gap-6 p-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading
                title="Locations"
                description="Sites whose schedules and announcements appear on their own TVs"
            />
            <Button as-child>
                <Link :href="create()"><Plus /> New location</Link>
            </Button>
        </div>

        <div class="overflow-x-auto rounded-xl border">
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-left text-muted-foreground">
                    <tr>
                        <th class="px-4 py-3 font-medium">Name</th>
                        <th class="px-4 py-3 font-medium">Status</th>
                        <th class="px-4 py-3 font-medium">Editors</th>
                        <th class="px-4 py-3 font-medium">Order</th>
                        <th class="px-4 py-3">
                            <span class="sr-only">Actions</span>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="location in locations"
                        :key="location.id"
                        class="border-t"
                        :class="{
                            'text-muted-foreground': !location.is_active,
                        }"
                    >
                        <td class="px-4 py-3 font-medium">
                            {{ location.name }}
                        </td>
                        <td class="px-4 py-3">
                            <StatusBadge :active="location.is_active" />
                        </td>
                        <td class="px-4 py-3">{{ location.users_count }}</td>
                        <td class="px-4 py-3">{{ location.sort_order }}</td>
                        <td class="px-4 py-3">
                            <div class="flex justify-end gap-2">
                                <Button variant="outline" size="sm" as-child>
                                    <Link :href="edit(location.id)">Edit</Link>
                                </Button>
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    class="text-destructive"
                                    @click="remove(location)"
                                >
                                    Delete
                                </Button>
                            </div>
                        </td>
                    </tr>
                    <tr v-if="locations.length === 0">
                        <td
                            colspan="5"
                            class="px-4 py-8 text-center text-muted-foreground"
                        >
                            No locations yet.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
