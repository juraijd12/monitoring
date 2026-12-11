<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { confirm } from '@/composables/useConfirm';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { index, store, update } from '@/routes/admin/locations';
import {
    destroy as destroyPin,
    store as storePin,
} from '@/routes/admin/locations/pin';

type LocationData = {
    id: number;
    name: string;
    is_active: boolean;
    sort_order: number;
    display_pin: string | null;
    board_theme: string;
};

type EditorSummary = {
    id: number;
    name: string;
    is_active: boolean;
};

const props = defineProps<{
    location: LocationData | null;
    editors: EditorSummary[];
    displayUrl?: string;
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
    board_theme: props.location?.board_theme ?? 'light',
});

function submit(): void {
    form.submit(props.location ? update(props.location.id) : store());
}

async function newPin(): Promise<void> {
    const location = props.location!;

    if (
        !location.display_pin ||
        (await confirm({
            title: 'Make a new PIN?',
            message:
                'TVs using the current PIN are disconnected until you enter the new one.',
            confirmText: 'New PIN',
            danger: true,
        }))
    ) {
        router.post(storePin(location.id), {}, { preserveScroll: true });
    }
}

async function turnOffTvs(): Promise<void> {
    if (
        await confirm({
            title: 'Disconnect all TVs?',
            message: `Every TV showing ${props.location!.name} goes back to the PIN screen.`,
            confirmText: 'Disconnect',
            danger: true,
        })
    ) {
        router.delete(destroyPin(props.location!.id), { preserveScroll: true });
    }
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

            <div class="grid gap-2">
                <Label>Board look on TVs</Label>
                <div class="flex gap-2">
                    <label
                        v-for="option in [
                            { value: 'light', label: 'White board' },
                            { value: 'dark', label: 'Dark board' },
                        ]"
                        :key="option.value"
                        class="flex cursor-pointer items-center gap-2 rounded-md border px-3 py-2 text-sm has-checked:border-primary has-checked:bg-accent"
                    >
                        <input
                            v-model="form.board_theme"
                            type="radio"
                            name="board_theme"
                            :value="option.value"
                        />
                        <span
                            class="size-4 rounded-sm border"
                            :class="
                                option.value === 'light'
                                    ? 'bg-white'
                                    : 'bg-neutral-900'
                            "
                        />
                        {{ option.label }}
                    </label>
                </div>
                <p class="text-sm text-muted-foreground">
                    White suits most rooms. Dark glows less and suits dim rooms
                    or TVs left on all day.
                </p>
                <InputError :message="form.errors.board_theme" />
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
            <h3 class="text-sm font-medium">TV screens</h3>
            <template v-if="location.display_pin">
                <p class="font-mono text-3xl tracking-[0.3em]">
                    {{ location.display_pin }}
                </p>
                <p class="text-sm text-muted-foreground">
                    On the TV, open
                    <span class="font-mono text-foreground">{{
                        displayUrl
                    }}</span>
                    and enter this PIN once. The TV then shows this location's
                    published board and updates itself.
                </p>
                <div class="flex gap-2">
                    <Button variant="outline" size="sm" @click="newPin">
                        New PIN
                    </Button>
                    <Button variant="ghost" size="sm" @click="turnOffTvs">
                        Disconnect all TVs
                    </Button>
                </div>
            </template>
            <template v-else>
                <p class="text-sm text-muted-foreground">
                    TV access is off. Create a PIN to connect TVs to this
                    location.
                </p>
                <Button variant="outline" size="sm" @click="newPin">
                    Create TV PIN
                </Button>
            </template>
        </section>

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
