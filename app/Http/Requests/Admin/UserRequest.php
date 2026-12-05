<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use App\Models\Location;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

/**
 * Validates the admin "create user" and "edit user" forms.
 */
class UserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-system') ?? false;
    }

    protected function prepareForValidation(): void
    {
        foreach (['username', 'email'] as $field) {
            if (is_string($this->input($field))) {
                $value = Str::lower(trim($this->input($field)));
                $this->merge([$field => $value === '' ? null : $value]);
            }
        }

        if (is_string($this->input('name'))) {
            $this->merge(['name' => trim($this->input('name'))]);
        }

        // Administrators manage every location, so they never hold assignments.
        if ($this->input('role') === UserRole::Admin->value) {
            $this->merge(['location_ids' => []]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $user = $this->targetUser();

        return [
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:50', 'regex:'.User::USERNAME_PATTERN, Rule::unique(User::class)->ignore($user)],
            'email' => ['nullable', 'string', 'email', 'max:255', Rule::unique(User::class)->ignore($user)],
            'role' => ['required', Rule::enum(UserRole::class)],
            'is_active' => ['required', 'boolean'],
            'password' => [$user === null ? 'required' : 'nullable', 'string', 'confirmed', Password::defaults()],
            'location_ids' => ['present', 'array'],
            'location_ids.*' => ['integer', 'distinct', Rule::exists(Location::class, 'id')],
        ];
    }

    /**
     * @return array<int, Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            fn (Validator $validator) => $this->ensureOnlyAssignableLocations($validator),
            fn (Validator $validator) => $this->ensureAdministratorsRemain($validator),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'username.regex' => 'The username may only contain letters, numbers, dots, dashes and underscores.',
        ];
    }

    /**
     * The user being edited, or null when creating one.
     */
    public function targetUser(): ?User
    {
        $user = $this->route('user');

        return $user instanceof User ? $user : null;
    }

    /**
     * New assignments must be active locations. Locations a user is already
     * assigned to may be kept even if they were deactivated since, so saving
     * the form never silently drops existing assignments.
     */
    private function ensureOnlyAssignableLocations(Validator $validator): void
    {
        if ($validator->errors()->has('location_ids') || $validator->errors()->has('location_ids.*')) {
            return;
        }

        $requested = collect((array) $this->input('location_ids'))->map(fn ($id) => (int) $id);

        if ($requested->isEmpty()) {
            return;
        }

        $allowed = Location::query()->active()->pluck('id')
            ->merge($this->targetUser()?->locations()->pluck('locations.id') ?? []);

        if ($requested->diff($allowed)->isNotEmpty()) {
            $validator->errors()->add('location_ids', 'Inactive locations cannot be assigned.');
        }
    }

    /**
     * Never lock everyone out: administrators cannot demote or deactivate
     * themselves. Because only active administrators reach this form, at
     * least one active administrator therefore always remains.
     */
    private function ensureAdministratorsRemain(Validator $validator): void
    {
        $user = $this->targetUser();

        if ($user === null || ! $user->is($this->user())) {
            return;
        }

        $staysActiveAdmin = $this->input('role') === UserRole::Admin->value && $this->boolean('is_active');

        if (! $staysActiveAdmin) {
            $validator->errors()->add('role', 'You cannot remove your own administrator access or deactivate your own account.');
        }
    }
}
