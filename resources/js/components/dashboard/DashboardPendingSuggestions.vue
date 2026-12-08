<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import DashboardSection from '@/components/dashboard/DashboardSection.vue';
import { useConversationDisplay } from '@/composables/useConversationDisplay';
import { show } from '@/routes/conversations';
import type { PendingSuggestion } from '@/types';

defineProps<{
    suggestions: PendingSuggestion[];
}>();

const { conversationTitle, formatMessageTime } = useConversationDisplay();
</script>

<template>
    <DashboardSection
        title="Sugestões para aprovar"
        :count="suggestions.length"
        empty-message="Nenhuma sugestão aguardando."
    >
        <li v-for="suggestion in suggestions" :key="suggestion.id">
            <Link
                :href="show(suggestion.conversation.id)"
                class="flex items-center justify-between gap-4 px-4 py-3 text-sm hover:bg-muted"
            >
                <div class="min-w-0">
                    <p class="truncate font-medium">
                        {{ conversationTitle(suggestion.conversation) }}
                    </p>
                    <p class="truncate text-muted-foreground">
                        {{ suggestion.content }}
                    </p>
                </div>
                <span class="shrink-0 text-xs text-muted-foreground">
                    {{ formatMessageTime(suggestion.created_at) }}
                </span>
            </Link>
        </li>
    </DashboardSection>
</template>
