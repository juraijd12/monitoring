<?php

namespace App\Http\Requests;

use App\Models\Category;
use App\Models\Location;
use App\Support\BoardContent;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Saving or publishing a location's board. Only users who may manage that
 * (active) location get past authorization.
 *
 * @phpstan-import-type Content from BoardContent
 */
class BoardRequest extends FormRequest
{
    public function authorize(): bool
    {
        $location = $this->route('location');

        return $location instanceof Location && $this->user()?->can('manage-location', $location) === true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return BoardContent::rulesFor('content', $this->input('content'));
    }

    /**
     * The validated board, with marks limited to existing categories.
     *
     * @return Content
     */
    public function content(): array
    {
        return self::clean((array) $this->validated('content'));
    }

    /**
     * @param  array<mixed>  $content
     * @return Content
     */
    public static function clean(array $content): array
    {
        $categoryIds = array_values(array_map('intval', Category::query()->pluck('id')->all()));

        return BoardContent::normalize($content, $categoryIds);
    }
}
