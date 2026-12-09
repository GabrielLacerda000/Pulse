import { usePhoneMask } from '@/composables/usePhoneMask';
import type { Conversation } from '@/types';

const timeFormatter = new Intl.DateTimeFormat('pt-BR', {
    hour: '2-digit',
    minute: '2-digit',
});

const dateFormatter = new Intl.DateTimeFormat('pt-BR', {
    day: '2-digit',
    month: '2-digit',
});

const dayHeadingFormatter = new Intl.DateTimeFormat('pt-BR', {
    weekday: 'long',
    day: '2-digit',
    month: 'long',
});

function isSameDay(a: Date, b: Date): boolean {
    return a.toDateString() === b.toDateString();
}

export function useConversationDisplay() {
    const { formatPhoneDisplay } = usePhoneMask();

    function conversationTitle(conversation: Conversation): string {
        return (
            conversation.lead?.company_name ??
            formatPhoneDisplay(conversation.phone)
        );
    }

    /** Hour only, as shown inside a chat bubble. */
    function formatBubbleTime(value: string | null): string {
        return value ? timeFormatter.format(new Date(value)) : '';
    }

    /** Hour for today, the date for any other day, as in a chat list. */
    function formatListTime(value: string | null): string {
        if (!value) {
            return '';
        }

        const date = new Date(value);

        return isSameDay(date, new Date())
            ? timeFormatter.format(date)
            : dateFormatter.format(date);
    }

    /** Label of the day separator between chat bubbles. */
    function formatDayHeading(value: string): string {
        const date = new Date(value);
        const now = new Date();
        const yesterday = new Date(now);
        yesterday.setDate(now.getDate() - 1);

        if (isSameDay(date, now)) {
            return 'Hoje';
        }

        if (isSameDay(date, yesterday)) {
            return 'Ontem';
        }

        return dayHeadingFormatter.format(date);
    }

    return {
        conversationTitle,
        formatBubbleTime,
        formatDayHeading,
        formatListTime,
        formatPhoneDisplay,
    };
}
