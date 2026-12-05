<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { index, store, update } from '@/routes/admin/users';
import type { LocationOption, RoleOption, UserRole } from '@/types';

type UserData = {
    id: number;
    name: string;
    username: string | null;
    email: string | null;
    role: UserRole;
    is_active: boolean;
    location_ids: number[];
};

const props = defineProps<{
    user: UserData | null;
    isSelf: boolean;
    roles: RoleOption[];
    locations: LocationOption[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Users', href: index() }],
    },
});

const form = useForm({
    name: props.user?.name ?? '',
    username: props.user?.username ?? '',
    email: props.user?.email ?? '',
    role: props.user?.role ?? ('editor' as UserRole),
    is_active: props.user?.is_active ?? true,
    password: '',
    password_confirmation: '',
    location_ids: [...(props.user?.location_ids ?? [])] as number[],
});

const generatedPassword = ref<string | null>(null);

function setLocation(id: number, checked: boolean): void {
    form.location_ids = checked
        ? [...form.location_ids, id]
        : form.location_ids.filter((locationId) => locationId !== id);
}

/** A random, easy-to-read password (no 0/O or 1/l/I look-alikes). */
function generatePassword(): void {
    const letters = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ';
    const digits = '23456789';
    const alphabet = letters + digits;
    const random = new Uint32Array(14);
    crypto.getRandomValues(random);

    let password = Array.from(
        random,
        (n) => alphabet[n % alphabet.length],
    ).join('');

    // Guarantee at least one letter and one digit.
    password =
        letters[random[0] % letters.length] +
        password.slice(1, -1) +
        digits[random[1] % digits.length];

    form.password = password;
    form.password_confirmation = password;
    generatedPassword.value = password;
}

function submit(): void {
    form.transform((data) => ({
        ...data,
        // Administrators manage every location, so they carry no assignments.
        location_ids: data.role === 'admin' ? [] : data.location_ids,
    })).submit(props.user ? update(props.user.id) : store(), {
        onSuccess: () => {
            generatedPassword.value = null;
        },
    });
}
</script>

<template>
    <Head :title="user ? `Edit ${user.name}` : 'New user'" />

    <div class="flex max-w-2xl flex-col gap-6 p-4">
        <Heading
            :title="user ? 'Edit user' : 'New user'"
            description="Users sign in with their username or email. Deactivate accounts instead of deleting them."
        />

        <form class="space-y-8" @submit.prevent="submit">
            <section class="space-y-4">
                <div class="grid gap-2">
                    <Label for="name">Full name</Label>
                    <Input
                        id="name"
                        v-model="form.name"
                        required
                        maxlength="255"
                    />
                    <InputError :message="form.errors.name" />
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="username">Username</Label>
                        <Input
                            id="username"
                            v-model="form.username"
                            required
                            maxlength="50"
                            autocapitalize="none"
                            spellcheck="false"
                            placeholder="e.g. jdelacruz"
                        />
                        <InputError :message="form.errors.username" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="email"
                            >Email
                            <span class="text-muted-foreground"
                                >(optional)</span
                            ></Label
                        >
                        <Input
                            id="email"
                            v-model="form.email"
                            type="email"
                            maxlength="255"
                            autocapitalize="none"
                        />
                        <InputError :message="form.errors.email" />
                    </div>
                </div>
            </section>

            <section class="space-y-4">
                <div class="grid gap-2">
                    <Label for="role">Role</Label>
                    <Select v-model="form.role" :disabled="isSelf">
                        <SelectTrigger id="role" class="w-56">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="role in roles"
                                :key="role.value"
                                :value="role.value"
                            >
                                {{ role.label }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                    <p class="text-sm text-muted-foreground">
                        Administrators manage everything. Editors manage
                        schedules and announcements for their assigned locations
                        only.
                    </p>
                    <InputError :message="form.errors.role" />
                </div>

                <div class="grid gap-2">
                    <Label for="is_active" class="flex items-center gap-3">
                        <Checkbox
                            id="is_active"
                            v-model="form.is_active"
                            :disabled="isSelf"
                        />
                        <span>Active</span>
                    </Label>
                    <p class="text-sm text-muted-foreground">
                        <template v-if="isSelf">
                            You can't change your own role or deactivate your
                            own account.
                        </template>
                        <template v-else>
                            Deactivated users can't sign in and are signed out
                            immediately. Their history is kept.
                        </template>
                    </p>
                    <InputError :message="form.errors.is_active" />
                </div>
            </section>

            <section v-if="form.role === 'editor'" class="space-y-3">
                <div>
                    <h3 class="text-sm font-medium">Assigned locations</h3>
                    <p class="text-sm text-muted-foreground">
                        Only active locations can be assigned.
                    </p>
                </div>

                <div
                    v-if="locations.length > 0"
                    class="grid gap-2 rounded-lg border p-4 sm:grid-cols-2"
                >
                    <Label
                        v-for="location in locations"
                        :key="location.id"
                        :for="`location-${location.id}`"
                        class="flex items-center gap-3 font-normal"
                    >
                        <Checkbox
                            :id="`location-${location.id}`"
                            :model-value="
                                form.location_ids.includes(location.id)
                            "
                            @update:model-value="
                                (value) =>
                                    setLocation(location.id, value === true)
                            "
                        />
                        <span
                            :class="{
                                'text-muted-foreground': !location.is_active,
                            }"
                        >
                            {{ location.name }}
                            <template v-if="!location.is_active"
                                >(inactive)</template
                            >
                        </span>
                    </Label>
                </div>
                <p v-else class="text-sm text-amber-600">
                    There are no active locations yet. Create one on the
                    Locations page first.
                </p>
                <InputError :message="form.errors.location_ids" />
            </section>

            <section class="space-y-4">
                <div>
                    <h3 class="text-sm font-medium">
                        {{ user ? 'Reset password' : 'Password' }}
                    </h3>
                    <p class="text-sm text-muted-foreground">
                        <template v-if="user">
                            Leave blank to keep the current password. Setting a
                            new one signs the user out of other devices.
                        </template>
                        <template v-else>
                            Give this password to the user. They can change it
                            later under Settings → Security.
                        </template>
                    </p>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="password">{{
                            user ? 'New password' : 'Password'
                        }}</Label>
                        <PasswordInput
                            id="password"
                            v-model="form.password"
                            :required="!user"
                            autocomplete="new-password"
                        />
                        <InputError :message="form.errors.password" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="password_confirmation"
                            >Confirm password</Label
                        >
                        <PasswordInput
                            id="password_confirmation"
                            v-model="form.password_confirmation"
                            :required="!user || form.password !== ''"
                            autocomplete="new-password"
                        />
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        @click="generatePassword"
                    >
                        Generate password
                    </Button>
                    <span v-if="generatedPassword" class="text-sm">
                        Generated:
                        <code class="rounded bg-muted px-2 py-1 font-mono">{{
                            generatedPassword
                        }}</code>
                    </span>
                </div>
            </section>

            <div class="flex items-center gap-3">
                <Button type="submit" :disabled="form.processing">
                    <Spinner v-if="form.processing" />
                    {{ user ? 'Save changes' : 'Create user' }}
                </Button>
                <Button variant="ghost" as-child>
                    <Link :href="index()">Cancel</Link>
                </Button>
            </div>
        </form>
    </div>
</template>
