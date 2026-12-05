<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { index, store, update } from '@/routes/admin/locations';

type LocationData = {
    id: number;
    name: string;
    is_active: boolean;
    sort_order: number;
};

type EditorSummary = {
    id: number;
    name: string;
    is_active: boolean;
};

const props = defineProps<{
    location: LocationData | null;
    editors: EditorSummary[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Locations', href: index() }],
    },
});

const form = useForm({
    name: props.location?.name ?? '',
    sort_order: props.location?.sort_order ?? 0,
    is_active: props.location?.is_active ?? true,
});

function submit(): void {
    form.submit(props.location ? update(props.location.id) : store());
}
</script>

<template>
    <Head :title="location ? `Edit ${location.name}` : 'New location'" />

    <div class="flex max-w-xl flex-col gap-6 p-4">
        <Heading
            :title="location ? 'Edit location' : 'New location'"
            description="Locations are deactivated rather than deleted once in use, so their history is kept."
        />

        <form class="space-y-6" @submit.prevent="submit">
            <div class="grid gap-2">
                <Label for="name">Name</Label>
                <Input
                    id="name"
                    v-model="form.name"
                    required
                    maxlength="100"
                    placeholder="e.g. Warehouse"
                />
                <InputError :message="form.errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="sort_order">Display order</Label>
                <Input
                    id="sort_order"
                    v-model.number="form.sort_order"
                    type="number"
                    min="0"
                    max="9999"
                    class="w-32"
                />
                <p class="text-sm text-muted-foreground">
                    Lower numbers appear first in lists.
                </p>
                <InputError :message="form.errors.sort_order" />
            </div>

            <div class="grid gap-2">
                <Label for="is_active" class="flex items-center gap-3">
                    <Checkbox id="is_active" v-model="form.is_active" />
                    <span>Active</span>
                </Label>
                <p class="text-sm text-muted-foreground">
                    Inactive locations can't be assigned to editors. Existing
                    assignments and records are kept.
                </p>
                <InputError :message="form.errors.is_active" />
            </div>

            <div class="flex items-center gap-3">
                <Button type="submit" :disabled="form.processing">
                    <Spinner v-if="form.processing" />
                    {{ location ? 'Save changes' : 'Create location' }}
                </Button>
                <Button variant="ghost" as-child>
                    <Link :href="index()">Cancel</Link>
                </Button>
            </div>
        </form>

        <section v-if="location" class="space-y-2">
            <h3 class="text-sm font-medium">Assigned editors</h3>
            <ul v-if="editors.length > 0" class="space-y-1 text-sm">
                <li
                    v-for="editor in editors"
                    :key="editor.id"
                    class="flex items-center gap-2"
                >
                    {{ editor.name }}
                    <StatusBadge v-if="!editor.is_active" :active="false" />
                </li>
            </ul>
            <p v-else class="text-sm text-muted-foreground">
                No editors assigned. Assign editors from the Users page.
            </p>
        </section>
    </div>
</template>
