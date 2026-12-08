<?php

namespace App\Models;

use App\Support\BoardContent;
use Database\Factories\BoardTemplateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A board layout an administrator saved for reuse.
 *
 * @phpstan-import-type Content from BoardContent
 *
 * @property int $id
 * @property string $name
 * @property Content $content
 */
#[Fillable(['name', 'content'])]
class BoardTemplate extends Model
{
    /** @use HasFactory<BoardTemplateFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['content' => 'array'];
    }
}
