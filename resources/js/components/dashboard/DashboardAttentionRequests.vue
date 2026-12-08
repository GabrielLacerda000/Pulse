<script setup lang="ts">
import ConversationListRow from '@/components/conversations/ConversationListRow.vue';
import DashboardSection from '@/components/dashboard/DashboardSection.vue';
import type { ConversationListItem } from '@/types';

defineProps<{
    conversations: ConversationListItem[];
}>();
</script>

<template>
    <DashboardSection
        title="Precisam de você"
        :count="conversations.length"
        empty-message="Nenhuma conversa precisa de você."
    >
        <li v-for="conversation in conversations" :key="conversation.id">
            <ConversationListRow
                :conversation="conversation"
                :time="conversation.last_message_at"
            >
                <p class="text-muted-foreground">
                    {{ conversation.attention_request?.reason }}
                </p>
            </ConversationListRow>
        </li>
    </DashboardSection>
</template>
