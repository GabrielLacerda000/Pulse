import { computed, shallowRef, watch } from 'vue';
import type { Message } from '@/types';

/**
 * Every message the page has received, oldest first.
 *
 * A full visit, such as the one that follows a reply, brings back only the
 * latest page, so the older pages already scrolled into view are kept here.
 */
export function useMessageHistory(received: () => Message[]) {
    const byId = shallowRef(new Map<number, Message>());

    watch(
        received,
        (messages) => {
            const next = new Map(byId.value);
            messages.forEach((message) => next.set(message.id, message));
            byId.value = next;
        },
        { immediate: true },
    );

    const messages = computed(() =>
        [...byId.value.values()].sort(
            (a, b) =>
                Date.parse(a.sent_at) - Date.parse(b.sent_at) || a.id - b.id,
        ),
    );

    /** For a change to a message the server will not send again. */
    function patchMessage(id: number, changes: Partial<Message>) {
        const message = byId.value.get(id);

        if (message) {
            byId.value = new Map(byId.value).set(id, {
                ...message,
                ...changes,
            });
        }
    }

    return { messages, patchMessage };
}
