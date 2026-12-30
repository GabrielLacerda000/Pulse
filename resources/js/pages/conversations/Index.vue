<script setup lang="ts">
import { Head, usePoll } from '@inertiajs/vue3';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import ConversationListPanel from '@/components/conversations/ConversationListPanel.vue';
import type { ConversationListItem, Paginated } from '@/types';

const props = defineProps<{
    conversations: Paginated<ConversationListItem>;
    filters: { attention: boolean; unread: boolean };
    unreadCount: number;
}>();

defineOptions({
    layout: { panels: true },
});

usePoll(5000, { only: ['conversations', 'unreadCount'] });
</script>

<template>
    <Head title="Conversas" />

    <div class="flex min-h-0 flex-1 gap-2">
        <ConversationListPanel
            class="w-full min-[900px]:w-[330px] min-[900px]:shrink-0"
            :conversations="props.conversations"
            :filters="props.filters"
            :unread-count="props.unreadCount"
        />

        <div
            class="hidden min-w-0 flex-1 flex-col items-center justify-center gap-3 rounded-lg border border-border bg-card p-6 text-center min-[900px]:flex"
        >
            <AppLogoIcon class="size-12" />
            <p class="text-h3 text-foreground">Escolha uma conversa</p>
            <p class="text-sm text-muted-foreground">
                As mensagens do WhatsApp aparecem aqui.
            </p>
        </div>
    </div>
</template>
