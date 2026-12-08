<script setup lang="ts">
import { Head, Link, router, usePoll } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import LeadsPagination from '@/components/LeadsPagination.vue';
import { Button } from '@/components/ui/button';
import { useConversationDisplay } from '@/composables/useConversationDisplay';
import { dashboard } from '@/routes';
import { index, show } from '@/routes/conversations';
import type { ConversationListItem, Paginated } from '@/types';

const props = defineProps<{
    conversations: Paginated<ConversationListItem>;
    filters: { attention: boolean };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Conversas', href: index() },
        ],
    },
});

const { conversationTitle, formatMessageTime } = useConversationDisplay();

usePoll(5000, { only: ['conversations'] });

function visit(attention: boolean, page = 1) {
    router.get(
        index.url(),
        { page, ...(attention ? { attention: 1 } : {}) },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

function goToPage(page: number) {
    visit(props.filters.attention, page);
}
</script>

<template>
    <Head title="Conversas" />

    <div class="flex flex-col gap-6 p-6">
        <Heading
            title="Conversas"
            description="Mensagens trocadas pelo WhatsApp"
        />

        <div class="flex gap-2">
            <Button
                size="sm"
                :variant="props.filters.attention ? 'outline' : 'default'"
                :aria-pressed="!props.filters.attention"
                @click="visit(false)"
            >
                Todas
            </Button>
            <Button
                size="sm"
                :variant="props.filters.attention ? 'default' : 'outline'"
                :aria-pressed="props.filters.attention"
                @click="visit(true)"
            >
                Precisam de você
            </Button>
        </div>

        <div class="overflow-hidden rounded-xl border border-border">
            <p
                v-if="props.conversations.data.length === 0"
                class="px-4 py-8 text-center text-sm text-muted-foreground"
            >
                {{
                    props.filters.attention
                        ? 'Nenhuma conversa precisa de você.'
                        : 'Nenhuma conversa ainda.'
                }}
            </p>
            <ul v-else class="divide-y divide-border/60">
                <li
                    v-for="conversation in props.conversations.data"
                    :key="conversation.id"
                >
                    <Link
                        :href="show(conversation.id)"
                        class="flex items-center justify-between gap-4 px-4 py-3 text-sm hover:bg-muted"
                    >
                        <div class="min-w-0">
                            <p class="truncate font-medium text-foreground">
                                {{ conversationTitle(conversation) }}
                            </p>
                            <p class="truncate text-muted-foreground">
                                <span
                                    v-if="
                                        conversation.latest_message?.status ===
                                        'failed'
                                    "
                                    class="font-medium text-destructive"
                                >
                                    Falha no envio ·
                                </span>
                                <span
                                    v-if="
                                        conversation.latest_message
                                            ?.direction === 'outbound'
                                    "
                                >
                                    Você:
                                </span>
                                {{
                                    conversation.latest_message?.media_label ??
                                    conversation.latest_message?.content
                                }}
                            </p>
                            <p
                                v-if="conversation.attention_request"
                                class="truncate text-xs font-medium text-destructive"
                            >
                                Precisa de você:
                                {{ conversation.attention_request.reason }}
                            </p>
                        </div>
                        <span class="shrink-0 text-xs text-muted-foreground">
                            {{
                                formatMessageTime(conversation.last_message_at)
                            }}
                        </span>
                    </Link>
                </li>
            </ul>
        </div>

        <LeadsPagination
            :current-page="props.conversations.current_page"
            :last-page="props.conversations.last_page"
            @change="goToPage"
        />
    </div>
</template>
