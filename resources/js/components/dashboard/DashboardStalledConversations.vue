<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import DashboardSection from '@/components/dashboard/DashboardSection.vue';
import { useConversationDisplay } from '@/composables/useConversationDisplay';
import { show } from '@/routes/conversations';
import type { ConversationListItem } from '@/types';

defineProps<{
    conversations: ConversationListItem[];
}>();

const { conversationTitle, formatMessageTime } = useConversationDisplay();
</script>

<template>
    <DashboardSection
        title="Conversas paradas há 3 dias ou mais"
        :count="conversations.length"
        empty-message="Nenhuma conversa parada."
    >
        <li v-for="conversation in conversations" :key="conversation.id">
            <Link
                :href="show(conversation.id)"
                class="flex items-center justify-between gap-4 px-4 py-3 text-sm hover:bg-muted"
            >
                <div class="min-w-0">
                    <p class="truncate font-medium">
                        {{ conversationTitle(conversation) }}
                    </p>
                    <p class="truncate text-muted-foreground">
                        <span
                            v-if="
                                conversation.latest_message?.direction ===
                                'outbound'
                            "
                        >
                            Você:
                        </span>
                        {{
                            conversation.latest_message?.media_label ??
                            conversation.latest_message?.content
                        }}
                    </p>
                </div>
                <span class="shrink-0 text-xs text-muted-foreground">
                    {{ formatMessageTime(conversation.last_message_at) }}
                </span>
            </Link>
        </li>
    </DashboardSection>
</template>
