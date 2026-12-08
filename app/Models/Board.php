<?php

namespace App\Models;

use App\Support\BoardContent;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A location's whiteboard: the editor's draft, the published copy TVs show,
 * and the copy that was on screen before (so one publish can be undone).
 *
 * @phpstan-import-type Content from BoardContent
 *
 * @property int $id
 * @property int $location_id
 * @property Content $draft
 * @property Content|null $published
 * @property Carbon|null $published_at
 * @property int|null $published_by
 * @property Content|null $previous_content
 * @property Carbon|null $previous_published_at
 * @property int|null $previous_published_by
 */
#[Fillable(['location_id', 'draft'])]
class Board extends Model
{
    protected function casts(): array
    {
        return [
            'draft' => 'array',
            'published' => 'array',
            'published_at' => 'datetime',
            'previous_content' => 'array',
            'previous_published_at' => 'datetime',
        ];
    }

    /**
     * The location's board, or an unsaved one holding the default layout.
     */
    public static function forLocation(Location $location): self
    {
        return self::query()->firstOrNew(
            ['location_id' => $location->id],
            ['draft' => BoardContent::default()],
        );
    }

    /**
     * Puts the content on screen (and in the draft), keeping what was on
     * screen until now as the version an undo goes back to.
     *
     * @param  Content  $content
     */
    public function publish(array $content, User $user): void
    {
        $this->forceFill([
            'previous_content' => $this->published,
            'previous_published_at' => $this->published_at,
            'previous_published_by' => $this->published_by,
            'draft' => $content,
            'published' => $content,
            'published_at' => now(),
            'published_by' => $user->id,
        ])->save();
    }

    /**
     * Undo: the previous version goes back on screen. The version it
     * replaces becomes the new "previous", so undoing again swaps back.
     */
    public function restorePrevious(User $user): void
    {
        if ($this->previous_content === null) {
            return;
        }

        $this->publish($this->previous_content, $user);
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function previousPublisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'previous_published_by');
    }
}
