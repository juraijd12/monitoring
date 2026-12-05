<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UserRequest;
use App\Models\Location;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Administrator management of user accounts and their location
 * assignments. Users are deactivated, never deleted, so their history is
 * kept. Access is restricted to administrators by the route group's
 * "can:manage-system" middleware.
 */
class UserController extends Controller
{
    public function index(): Response
    {
        $users = User::query()
            ->with(['locations' => fn ($query) => $query->ordered()])
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();

        return Inertia::render('admin/users/Index', [
            'users' => $users->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'email' => $user->email,
                'role' => $user->role->value,
                'is_active' => $user->is_active,
                'last_login_at' => $user->last_login_at?->toIso8601String(),
                'locations' => $user->locations->map(fn (Location $location) => $location->only(['id', 'name', 'is_active'])),
            ]),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('admin/users/Form', [
            'user' => null,
            'isSelf' => false,
            'roles' => $this->roleOptions(),
            'locations' => $this->locationOptions(Location::query()->active()->ordered()->get()),
        ]);
    }

    public function store(UserRequest $request): RedirectResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($data): void {
            $user = new User;
            $user->fill([
                'name' => $data['name'],
                'username' => $data['username'],
                'email' => $data['email'] ?? null,
                'role' => $data['role'],
                'is_active' => $data['is_active'],
                'password' => $data['password'],
            ]);
            $user->save();

            $user->locations()->sync($data['location_ids']);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('User created.')]);

        return to_route('admin.users.index');
    }

    public function edit(User $user): Response
    {
        $assigned = $user->locations()->ordered()->get();

        // Active locations, plus any inactive ones this user is still assigned to.
        $options = Location::query()->active()->ordered()->get()
            ->merge($assigned)
            ->unique('id')
            ->sortBy([['sort_order', 'asc'], ['name', 'asc']])
            ->values();

        return Inertia::render('admin/users/Form', [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'email' => $user->email,
                'role' => $user->role->value,
                'is_active' => $user->is_active,
                'location_ids' => $assigned->pluck('id'),
            ],
            'isSelf' => $user->is(request()->user()),
            'roles' => $this->roleOptions(),
            'locations' => $this->locationOptions(new Collection($options->all())),
        ]);
    }

    public function update(UserRequest $request, User $user): RedirectResponse
    {
        $data = $request->validated();
        $passwordChanged = filled($data['password'] ?? null);
        $deactivated = $user->is_active && ! $data['is_active'];

        DB::transaction(function () use ($user, $data, $passwordChanged): void {
            $user->fill([
                'name' => $data['name'],
                'username' => $data['username'],
                'email' => $data['email'] ?? null,
                'role' => $data['role'],
                'is_active' => $data['is_active'],
            ]);

            if ($passwordChanged) {
                $user->password = $data['password'];
            }

            $user->save();

            $user->locations()->sync($data['location_ids']);
        });

        // A reset password or a deactivated account takes effect immediately.
        if (($passwordChanged || $deactivated) && ! $user->is($request->user())) {
            $user->invalidateSessions();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('User updated.')]);

        return to_route('admin.users.index');
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function roleOptions(): array
    {
        return array_map(
            fn (UserRole $role) => ['value' => $role->value, 'label' => $role->label()],
            UserRole::cases(),
        );
    }

    /**
     * @param  Collection<int, Location>  $locations
     * @return list<array<string, mixed>>
     */
    private function locationOptions(Collection $locations): array
    {
        return array_values(
            $locations->map(fn (Location $location) => $location->only(['id', 'name', 'is_active']))->all(),
        );
    }
}
