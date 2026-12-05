<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { create, edit, index } from '@/routes/admin/users';
import type { LocationOption, UserRole } from '@/types';

type UserRow = {
    id: number;
    name: string;
    username: string | null;
    email: string | null;
    role: UserRole;
    is_active: boolean;
    last_login_at: string | null;
    locations: LocationOption[];
};

defineProps<{
    users: UserRow[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Users', href: index() }],
    },
});

function formatDate(value: string | null): string {
    return value
        ? new Date(value).toLocaleString(undefined, {
              dateStyle: 'medium',
              timeStyle: 'short',
          })
        : 'Never';
}
</script>

<template>
    <Head title="Users" />

    <div class="flex flex-1 flex-col gap-6 p-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading
                title="Users"
                description="Employees who can update the board. Accounts are deactivated, never deleted."
            />
            <Button as-child>
                <Link :href="create()"><Plus /> New user</Link>
            </Button>
        </div>

        <div class="overflow-x-auto rounded-xl border">
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-left text-muted-foreground">
                    <tr>
                        <th class="px-4 py-3 font-medium">Name</th>
                        <th class="px-4 py-3 font-medium">Role</th>
                        <th class="px-4 py-3 font-medium">Locations</th>
                        <th class="px-4 py-3 font-medium">Status</th>
                        <th class="px-4 py-3 font-medium">Last login</th>
                        <th class="px-4 py-3">
                            <span class="sr-only">Actions</span>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="user in users"
                        :key="user.id"
                        class="border-t align-top"
                        :class="{ 'text-muted-foreground': !user.is_active }"
                    >
                        <td class="px-4 py-3">
                            <div class="font-medium">{{ user.name }}</div>
                            <div class="text-muted-foreground">
                                {{ user.username }}
                                <template v-if="user.email">
                                    · {{ user.email }}
                                </template>
                            </div>
                        </td>
                        <td class="px-4 py-3">
                            {{
                                user.role === 'admin'
                                    ? 'Administrator'
                                    : 'Editor'
                            }}
                        </td>
                        <td class="px-4 py-3">
                            <span
                                v-if="user.role === 'admin'"
                                class="text-muted-foreground"
                            >
                                All locations
                            </span>
                            <div
                                v-else-if="user.locations.length > 0"
                                class="flex flex-wrap gap-1"
                            >
                                <Badge
                                    v-for="location in user.locations"
                                    :key="location.id"
                                    variant="outline"
                                    :class="{
                                        'line-through opacity-60':
                                            !location.is_active,
                                    }"
                                    :title="
                                        location.is_active
                                            ? undefined
                                            : 'Inactive location'
                                    "
                                >
                                    {{ location.name }}
                                </Badge>
                            </div>
                            <span v-else class="text-amber-600"
                                >None assigned</span
                            >
                        </td>
                        <td class="px-4 py-3">
                            <StatusBadge :active="user.is_active" />
                        </td>
                        <td class="px-4 py-3 whitespace-nowrap">
                            {{ formatDate(user.last_login_at) }}
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex justify-end">
                                <Button variant="outline" size="sm" as-child>
                                    <Link :href="edit(user.id)">Edit</Link>
                                </Button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
