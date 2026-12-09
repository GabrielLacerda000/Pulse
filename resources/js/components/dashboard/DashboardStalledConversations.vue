<script setup lang="ts">
import ConversationListRow from '@/components/conversations/ConversationListRow.vue';
import ConversationMessagePreview from '@/components/conversations/ConversationMessagePreview.vue';
import DashboardSection from '@/components/dashboard/DashboardSection.vue';
import type { ConversationListItem } from '@/types';

defineProps<{
    conversations: ConversationListItem[];
    afterDays: number;
}>();
</script>

<template>
    <DashboardSection
        :title="`Conversas paradas há ${afterDays} dias ou mais`"
        :count="conversations.length"
        empty-message="Nenhuma conversa parada."
    >
        <li v-for="conversation in conversations" :key="conversation.id">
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
