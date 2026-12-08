<?php

namespace App\Models;

use Database\Factories\LocationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * A site whose schedules and announcements are shown on its own TVs.
 *
 * @property int $id
 * @property string $name
 * @property bool $is_active
 * @property int $sort_order
 * @property string|null $display_pin
 * @property string $board_theme one of Location::THEMES
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'is_active', 'sort_order', 'board_theme'])]
class Location extends Model
{
    /** Board looks: a white whiteboard (default) or a dark screen. */
    public const THEMES = ['light', 'dark'];

    /** @use HasFactory<LocationFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * Editors assigned to manage this location.
     *
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }

    /**
     * Gives the location a new random TV PIN, disconnecting TVs paired with
     * the old one. PINs are unique so a TV needs only the PIN to pair.
     */
    public function regenerateDisplayPin(): string
    {
        do {
            $pin = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        } while (self::query()->where('display_pin', $pin)->exists());

        $this->forceFill(['display_pin' => $pin])->save();

        return $pin;
    }

    /**
     * Whether other records depend on this location, in which case it must
     * be deactivated instead of deleted. Its board is deleted with it.
     */
    public function isInUse(): bool
    {
        return $this->users()->exists();
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function ordered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('name');
    }
}
