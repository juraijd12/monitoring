/**
 * Small helpers shared by the board editor. The TV page has the same logic
 * in ES5 (display/board.blade.php); keep them in step.
 */

const WEEKDAYS = [
    'sunday',
    'monday',
    'tuesday',
    'wednesday',
    'thursday',
    'friday',
    'saturday',
];

/**
 * Whether a row or column label names the given weekday (0 = Sunday):
 * "Tuesday", "Tue", "tues", "TUE 12/8" all match Tuesday.
 */
export function namesWeekday(label: string, weekday: number): boolean {
    const word =
        label
            .trim()
            .toLowerCase()
            .split(/[^a-z]/)[0] ?? '';

    return word.length >= 3 && WEEKDAYS[weekday]!.startsWith(word);
}

/** "#2563eb" → "rgba(37, 99, 235, 0.45)", the cell tint for a category. */
export function tint(hex: string, alpha = 0.45): string {
    const n = parseInt(hex.slice(1), 16);

    return `rgba(${(n >> 16) & 255}, ${(n >> 8) & 255}, ${n & 255}, ${alpha})`;
}
