<?php

namespace App\Http\Requests;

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
        $columns = $this->input('content.columns');

        return BoardContent::rules('content', is_array($columns) ? count($columns) : 0);
    }

    /**
     * @return Content
     */
    public function content(): array
    {
        return BoardContent::normalize((array) $this->validated('content'));
    }
}
