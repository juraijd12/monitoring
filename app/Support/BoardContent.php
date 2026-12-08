<?php

namespace App\Support;

/**
 * The shape of a whiteboard, shared by boards and templates:
 *
 *   title    shown in the header, beside the company logo and clock
 *   columns  header cells (none = no table, the notice fills the screen)
 *   rows     one array of cells per row, as many cells as columns
 *   marks    same shape as rows: a category id to color the cell, or null
 *   notice   a line along the bottom
 *
 * @phpstan-type Content array{title: string, columns: list<string>, rows: list<list<string>>, marks: list<list<int|null>>, notice: string}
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
    public static function rules(string $key, int $columnCount, int $rowCount): array
    {
        return [
            $key => ['required', 'array:title,columns,rows,marks,notice'],
            "{$key}.title" => ['nullable', 'string', 'max:150'],
            "{$key}.notice" => ['nullable', 'string', 'max:300'],
            "{$key}.columns" => ['present', 'array', 'max:'.self::MAX_COLUMNS],
            "{$key}.columns.*" => ['nullable', 'string', 'max:60'],
            "{$key}.rows" => ['present', 'array', 'max:'.self::MAX_ROWS],
            "{$key}.rows.*" => ['array', 'size:'.$columnCount],
            "{$key}.rows.*.*" => ['nullable', 'string', 'max:200'],
            "{$key}.marks" => ['sometimes', 'array', 'size:'.$rowCount],
            "{$key}.marks.*" => ['array', 'size:'.$columnCount],
            "{$key}.marks.*.*" => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * Rules for content found in the request under the given key.
     *
     * @param  array<mixed>|null  $content
     * @return array<string, mixed>
     */
    public static function rulesFor(string $key, mixed $content): array
    {
        $columns = is_array($content) && is_array($content['columns'] ?? null) ? count($content['columns']) : 0;
        $rows = is_array($content) && is_array($content['rows'] ?? null) ? count($content['rows']) : 0;

        return self::rules($key, $columns, $rows);
    }

    /**
     * Rebuilds content in the canonical shape: empty cells arrive as null
     * (Laravel converts empty strings), older boards have no marks, and
     * marks pointing at unknown categories are dropped.
     *
     * @param  array<mixed>  $input
     * @param  list<int>|null  $categoryIds  known category ids; null keeps every id
     * @return Content
     */
    public static function normalize(array $input, ?array $categoryIds = null): array
    {
        $text = fn (mixed $value): string => is_string($value) ? $value : '';
        $list = fn (mixed $value): array => array_values(is_array($value) ? $value : []);

        $columns = array_map($text, $list($input['columns'] ?? null));
        $rows = array_map(fn (mixed $row) => array_map($text, $list($row)), $list($input['rows'] ?? null));
        $marks = $list($input['marks'] ?? null);

        $cleanMarks = [];
        foreach ($rows as $r => $row) {
            $markRow = $list($marks[$r] ?? null);
            $cleanMarks[] = array_map(function (int $c) use ($markRow, $categoryIds): ?int {
                $id = $markRow[$c] ?? null;
                $id = is_int($id) || (is_string($id) && ctype_digit($id)) ? (int) $id : null;

                return $id !== null && ($categoryIds === null || in_array($id, $categoryIds, true)) ? $id : null;
            }, array_keys($row));
        }

        return self::make($text($input['title'] ?? null), $columns, $rows, $text($input['notice'] ?? null), $cleanMarks);
    }

    /**
     * @param  list<string>  $columns
     * @param  list<list<string>>  $rows
     * @param  list<list<int|null>>|null  $marks
     * @return Content
     */
    private static function make(string $title, array $columns, array $rows, string $notice = '', ?array $marks = null): array
    {
        return [
            'title' => $title,
            'columns' => $columns,
            'rows' => $rows,
            'marks' => $marks ?? array_map(fn (array $row) => array_fill(0, count($row), null), $rows),
            'notice' => $notice,
        ];
    }
}
