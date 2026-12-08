<?php

namespace App\Support;

/**
 * The shape of a whiteboard, shared by boards and templates:
 *
 *   title    one line across the top
 *   columns  header cells (none = no table, the notice fills the screen)
 *   rows     one array of cells per row, as many cells as columns
 *   notice   a line along the bottom
 *
 * @phpstan-type Content array{title: string, columns: list<string>, rows: list<list<string>>, notice: string}
 */
final class BoardContent
{
    public const MAX_COLUMNS = 12;

    public const MAX_ROWS = 31;

    /**
     * Built-in starting layouts. Keys are stable; names are shown to users.
     *
     * @return array<string, array{name: string, content: Content}>
     */
    public static function builtInTemplates(): array
    {
        $days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

        return [
            'weekly-trucks' => [
                'name' => 'Weekly trucks',
                'content' => self::make('Truck schedule', ['Day', 'Truck 1', 'Truck 2', 'Truck 3', 'Truck 4'], array_map(fn (string $day) => [$day, '', '', '', ''], $days)),
            ],
            'daily-schedule' => [
                'name' => 'Daily schedule',
                'content' => self::make('Today', ['Time', 'Task', 'Who'], array_fill(0, 8, ['', '', ''])),
            ],
            'notice' => [
                'name' => 'Notice',
                'content' => self::make('Notice', [], [], 'Type the announcement here'),
            ],
            'blank-table' => [
                'name' => 'Blank table',
                'content' => self::make('', ['', '', ''], array_fill(0, 4, ['', '', ''])),
            ],
        ];
    }

    /**
     * What a location's board starts as before anyone edits it.
     *
     * @return Content
     */
    public static function default(): array
    {
        return self::builtInTemplates()['weekly-trucks']['content'];
    }

    /**
     * Validation rules for content submitted under the given key.
     *
     * @return array<string, mixed>
     */
    public static function rules(string $key, int $columnCount): array
    {
        return [
            $key => ['required', 'array:title,columns,rows,notice'],
            "{$key}.title" => ['nullable', 'string', 'max:150'],
            "{$key}.notice" => ['nullable', 'string', 'max:300'],
            "{$key}.columns" => ['present', 'array', 'max:'.self::MAX_COLUMNS],
            "{$key}.columns.*" => ['nullable', 'string', 'max:60'],
            "{$key}.rows" => ['present', 'array', 'max:'.self::MAX_ROWS],
            "{$key}.rows.*" => ['array', 'size:'.$columnCount],
            "{$key}.rows.*.*" => ['nullable', 'string', 'max:200'],
        ];
    }

    /**
     * Rebuilds validated input in the canonical shape (empty cells arrive
     * as null because Laravel converts empty strings).
     *
     * @param  array<mixed>  $input
     * @return Content
     */
    public static function normalize(array $input): array
    {
        $text = fn (mixed $value): string => is_string($value) ? $value : '';

        return self::make(
            $text($input['title'] ?? null),
            array_map($text, array_values((array) ($input['columns'] ?? []))),
            array_map(fn (mixed $row) => array_map($text, array_values((array) $row)), array_values((array) ($input['rows'] ?? []))),
            $text($input['notice'] ?? null),
        );
    }

    /**
     * @param  list<string>  $columns
     * @param  list<list<string>>  $rows
     * @return Content
     */
    private static function make(string $title, array $columns, array $rows, string $notice = ''): array
    {
        return ['title' => $title, 'columns' => $columns, 'rows' => $rows, 'notice' => $notice];
    }
}
