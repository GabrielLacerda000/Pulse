import { usePhoneMask } from '@/composables/usePhoneMask';
import type { Conversation } from '@/types';

const dateTimeFormatter = new Intl.DateTimeFormat('pt-BR', {
    dateStyle: 'short',
    timeStyle: 'short',
});

export function useConversationDisplay() {
    const { formatPhoneDisplay } = usePhoneMask();

    function conversationTitle(conversation: Conversation): string {
        return (
            conversation.lead?.company_name ??
            formatPhoneDisplay(conversation.phone)
        );
    }

    function formatMessageTime(value: string | null): string {
        return value ? dateTimeFormatter.format(new Date(value)) : '';
    }

    return { conversationTitle, formatMessageTime, formatPhoneDisplay };
}
