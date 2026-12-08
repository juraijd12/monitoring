<?php

namespace App\Models;

use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $name
 * @property string|null $username
 * @property string|null $email
 * @property UserRole $role
 * @property bool $is_active
 * @property string $password
 * @property Carbon|null $last_login_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'username', 'email', 'role', 'is_active', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Allowed usernames (stored lowercase): letters, numbers, dots, dashes
     * and underscores, e.g. "jdelacruz" or "juan.delacruz".
     */
    public const USERNAME_PATTERN = '/^[a-z0-9._-]+$/';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => UserRole::class,
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    /**
     * Locations this editor is assigned to. Administrators manage every
     * location and have no assignments.
     *
     * @return BelongsToMany<Location, $this>
     */
    public function locations(): BelongsToMany
    {
        return $this->belongsToMany(Location::class)->withTimestamps();
    }

    /**
     * Locations whose board this user may edit: every active location for
     * administrators, assigned active locations for editors.
     *
     * @return Builder<Location>
     */
    public function manageableLocations(): Builder
    {
        return Location::query()
            ->active()
            ->ordered()
            ->when(! $this->isAdmin(), fn (Builder $query) => $query
                ->whereHas('users', fn (Builder $users) => $users->whereKey($this->getKey())));
    }

    public function canManageLocation(Location $location): bool
    {
        return $this->is_active
            && $location->is_active
            && ($this->isAdmin() || $this->locations()->whereKey($location->getKey())->exists());
    }

    /**
     * Sign this user out everywhere: stored sessions and "remember me"
     * cookies. Used after an administrator resets the password or
     * deactivates the account.
     */
    public function invalidateSessions(): void
    {
        $this->forceFill(['remember_token' => Str::random(60)])->saveQuietly();

        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))
                ->table(config('session.table', 'sessions'))
                ->where('user_id', $this->getKey())
                ->delete();
        }
    }
}
