import { usePoll } from '@inertiajs/vue3';
import { watch } from 'vue';

/**
 * `usePoll` that only runs while the condition holds, starting and stopping as
 * it changes. Takes the same arguments as `usePoll`.
 */
export function usePollWhile(
    condition: () => boolean,
    interval: number,
    requestOptions: Parameters<typeof usePoll>[1] = {},
    options: Parameters<typeof usePoll>[2] = {},
): void {
    const { start, stop } = usePoll(interval, requestOptions, {
        ...options,
        autoStart: false,
    });

    watch(condition, (isActive) => (isActive ? start() : stop()), {
        immediate: true,
    });
}
