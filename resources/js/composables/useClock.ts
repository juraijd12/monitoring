import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import type { ComputedRef } from 'vue';

const WEEKDAYS = [
    'Sunday',
    'Monday',
    'Tuesday',
    'Wednesday',
    'Thursday',
    'Friday',
    'Saturday',
];

/**
 * The company's local time (not the viewer's), formatted like the TV shows
 * it: "2:05 PM" and "Tue, Dec 8, 2026". Ticks every 15 seconds.
 */
export function useClock(timeZone: string): {
    time: ComputedRef<string>;
    date: ComputedRef<string>;
    weekday: ComputedRef<number>;
} {
    const now = ref(new Date());
    let timer: ReturnType<typeof setInterval> | undefined;

    onMounted(() => {
        timer = setInterval(() => (now.value = new Date()), 15000);
    });
    onBeforeUnmount(() => clearInterval(timer));

    const format = (options: Intl.DateTimeFormatOptions) =>
        new Intl.DateTimeFormat('en-US', { timeZone, ...options });

    const timeFormat = format({ hour: 'numeric', minute: '2-digit' });
    const dateFormat = format({
        weekday: 'short',
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    });
    const weekdayFormat = format({ weekday: 'long' });

    return {
        time: computed(() => timeFormat.format(now.value)),
        date: computed(() => dateFormat.format(now.value)),
        weekday: computed(() =>
            WEEKDAYS.indexOf(weekdayFormat.format(now.value)),
        ),
    };
}
