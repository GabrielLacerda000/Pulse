<script setup lang="ts">
import { BellRing } from '@lucide/vue';
import ConversationListRow from '@/components/conversations/ConversationListRow.vue';
import DashboardSection from '@/components/dashboard/DashboardSection.vue';
import type { Paginated, ConversationListItem } from '@/types';

defineProps<{
    conversations: Paginated<ConversationListItem>;
}>();

defineEmits<{
    change: [page: number];
}>();
</script>

<template>
    <DashboardSection
        title="Precisam de você"
        description="Conversas que o agente passou para você"
        tone="attention"
        :icon="BellRing"
        :count="conversations.total"
        :current-page="conversations.current_page"
        :last-page="conversations.last_page"
        @change="$emit('change', $event)"
        empty-message="Nenhuma conversa precisa de você."
    >
        <li v-for="conversation in conversations.data" :key="conversation.id">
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
