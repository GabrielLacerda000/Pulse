<script setup lang="ts">
import { Hourglass } from '@lucide/vue';
import ConversationListRow from '@/components/conversations/ConversationListRow.vue';
import ConversationMessagePreview from '@/components/conversations/ConversationMessagePreview.vue';
import DashboardSection from '@/components/dashboard/DashboardSection.vue';
import type { Paginated, ConversationListItem } from '@/types';

defineProps<{
    conversations: Paginated<ConversationListItem>;
    afterDays: number;
}>();

defineEmits<{
    change: [page: number];
}>();
</script>

<template>
    <DashboardSection
        :title="`Conversas paradas há ${afterDays} dias ou mais`"
        description="Sem mensagens novas no período"
        :icon="Hourglass"
        :count="conversations.total"
        :current-page="conversations.current_page"
        :last-page="conversations.last_page"
        @change="$emit('change', $event)"
        empty-message="Nenhuma conversa parada."
    >
        <li v-for="conversation in conversations.data" :key="conversation.id">
            <ConversationListRow
                :conversation="conversation"
                :time="conversation.last_message_at"
            >
                <ConversationMessagePreview
                    :message="conversation.latest_message"
                />
            </ConversationListRow>
        </li>
    </DashboardSection>
</template>
