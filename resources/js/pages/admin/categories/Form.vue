<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { index, store, update } from '@/routes/admin/categories';

type CategoryData = {
    id: number;
    name: string;
    color: string;
    sort_order: number;
    is_active: boolean;
};

const props = defineProps<{
    category: CategoryData | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Categories', href: index() }],
    },
});

const form = useForm({
    name: props.category?.name ?? '',
    color: props.category?.color ?? '#2563eb',
    sort_order: props.category?.sort_order ?? 0,
    is_active: props.category?.is_active ?? true,
});

function submit(): void {
    form.submit(props.category ? update(props.category.id) : store());
}
</script>

<template>
    <Head :title="category ? `Edit ${category.name}` : 'New category'" />

    <div class="flex max-w-xl flex-col gap-6 p-4">
        <Heading
            :title="category ? 'Edit category' : 'New category'"
            description="Categories group schedule entries on the TV board."
        />

        <form class="space-y-6" @submit.prevent="submit">
            <div class="grid gap-2">
                <Label for="name">Name</Label>
                <Input
                    id="name"
                    v-model="form.name"
                    required
                    maxlength="100"
                    placeholder="e.g. Deliveries"
                />
                <InputError :message="form.errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="color">Color</Label>
                <div class="flex items-center gap-3">
                    <input
                        v-model="form.color"
                        type="color"
                        aria-label="Pick a color"
                        class="h-9 w-14 cursor-pointer rounded-md border bg-transparent p-1"
                    />
                    <Input
                        id="color"
                        v-model="form.color"
                        required
                        maxlength="7"
                        class="w-32 font-mono"
                        placeholder="#2563eb"
                    />
                </div>
                <InputError :message="form.errors.color" />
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
                    Lower numbers appear first on the board.
                </p>
                <InputError :message="form.errors.sort_order" />
            </div>

            <div class="grid gap-2">
                <Label for="is_active" class="flex items-center gap-3">
                    <Checkbox id="is_active" v-model="form.is_active" />
                    <span>Active</span>
                </Label>
                <p class="text-sm text-muted-foreground">
                    Inactive categories can't be chosen for new entries.
                    Existing entries keep their category.
                </p>
                <InputError :message="form.errors.is_active" />
            </div>

            <div class="flex items-center gap-3">
                <Button type="submit" :disabled="form.processing">
                    <Spinner v-if="form.processing" />
                    {{ category ? 'Save changes' : 'Create category' }}
                </Button>
                <Button variant="ghost" as-child>
                    <Link :href="index()">Cancel</Link>
                </Button>
            </div>
        </form>
    </div>
</template>
