<?php

namespace Database\Factories;

use App\Models\BoardTemplate;
use App\Support\BoardContent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BoardTemplate>
 */
class BoardTemplateFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Template '.fake()->unique()->numberBetween(1, 99999),
            'content' => BoardContent::default(),
        ];
    }
}
