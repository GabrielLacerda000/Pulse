<script setup lang="ts">
import { Head, router, usePoll } from '@inertiajs/vue3';
import { TriangleAlert } from '@lucide/vue';
import ConversationListRow from '@/components/conversations/ConversationListRow.vue';
import ConversationMessagePreview from '@/components/conversations/ConversationMessagePreview.vue';
import Heading from '@/components/Heading.vue';
import LeadsPagination from '@/components/LeadsPagination.vue';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import { index } from '@/routes/conversations';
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
                    <ConversationListRow
                        :conversation="conversation"
                        :time="conversation.last_message_at"
                    >
                        <ConversationMessagePreview
                            :message="conversation.latest_message"
                        />
                        <div
                            v-if="conversation.attention_request"
                            class="mt-2 flex min-w-0 items-center gap-2"
                        >
                            <span
                                class="inline-flex shrink-0 items-center gap-1 rounded-full bg-primary px-2 py-0.5 text-xs font-semibold text-primary-foreground"
                            >
                                <TriangleAlert class="size-3" />
                                Precisa de você
                            </span>
                            <span class="truncate text-sm text-foreground">
                                {{ conversation.attention_request.reason }}
                            </span>
                        </div>
                    </ConversationListRow>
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
