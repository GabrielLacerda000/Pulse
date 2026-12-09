<script setup lang="ts">
import ConversationListRow from '@/components/conversations/ConversationListRow.vue';
import DashboardSection from '@/components/dashboard/DashboardSection.vue';
import type { PendingSuggestion } from '@/types';

defineProps<{
    suggestions: PendingSuggestion[];
}>();
</script>

<template>
    <DashboardSection
        title="Sugestões para aprovar"
        :count="suggestions.length"
        empty-message="Nenhuma sugestão aguardando."
    >
        <li v-for="suggestion in suggestions" :key="suggestion.id">
            <ConversationListRow
                :conversation="suggestion.conversation"
                :time="suggestion.created_at"
            >
                <p class="truncate text-muted-foreground">
                    {{ suggestion.content }}
                </p>
            </ConversationListRow>
        </li>
    </DashboardSection>
</template>
