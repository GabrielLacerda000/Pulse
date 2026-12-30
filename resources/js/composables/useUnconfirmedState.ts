import { useNow } from '@vueuse/core';
import { computed } from 'vue';
import type { Message } from '@/types';

/** A send younger than this may still be on its way. */
const SENDING_FOR_MS = 60_000;

/** Null unless the message is unconfirmed. */
export function useUnconfirmedState(message: () => Message | null) {
    const now = useNow({ interval: 5_000 });

    return computed<'sending' | 'unconfirmed' | null>(() => {
        const current = message();

        if (current?.status !== 'unconfirmed') {
            return null;
        }

        return now.value.getTime() - Date.parse(current.sent_at) <
            SENDING_FOR_MS
            ? 'sending'
            : 'unconfirmed';
    });
}
