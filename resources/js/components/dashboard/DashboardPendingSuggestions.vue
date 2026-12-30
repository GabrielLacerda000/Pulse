<script setup lang="ts">
import { Sparkles } from '@lucide/vue';
import ConversationListRow from '@/components/conversations/ConversationListRow.vue';
import DashboardSection from '@/components/dashboard/DashboardSection.vue';
import type { Paginated, PendingSuggestion } from '@/types';

defineProps<{
    suggestions: Paginated<PendingSuggestion>;
}>();

defineEmits<{
    change: [page: number];
}>();
</script>

<template>
    <DashboardSection
        title="Sugestões para aprovar"
        description="Respostas escritas pelo agente"
        :icon="Sparkles"
        :count="suggestions.total"
        :current-page="suggestions.current_page"
        :last-page="suggestions.last_page"
        @change="$emit('change', $event)"
        empty-message="Nenhuma sugestão aguardando."
    >
        <li v-for="suggestion in suggestions.data" :key="suggestion.id">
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
