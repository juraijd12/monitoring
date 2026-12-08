<?php

namespace App\Models;

use App\Support\BoardContent;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A location's whiteboard: the editor's draft and the published copy TVs show.
 *
 * @phpstan-import-type Content from BoardContent
 *
 * @property int $id
 * @property int $location_id
 * @property Content $draft
 * @property Content|null $published
 * @property Carbon|null $published_at
 */
#[Fillable(['location_id', 'draft', 'published', 'published_at'])]
class Board extends Model
{
    protected function casts(): array
    {
        return [
            'draft' => 'array',
            'published' => 'array',
            'published_at' => 'datetime',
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
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }
}
