<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import ConversationListRow from '@/components/conversations/ConversationListRow.vue';
import ConversationMessagePreview from '@/components/conversations/ConversationMessagePreview.vue';
import ConversationNeedsYouBadge from '@/components/conversations/ConversationNeedsYouBadge.vue';
import LeadsPagination from '@/components/LeadsPagination.vue';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { useContentEnter } from '@/composables/useContentEnter';
import { index, show } from '@/routes/conversations';
import type { ConversationListItem, Paginated } from '@/types';

const props = defineProps<{
    conversations: Paginated<ConversationListItem>;
    filters: { attention: boolean; unread: boolean };
    unreadCount: number;
    activeId?: number;
}>();

const page = usePage();

const attentionCount = computed(() => page.props.attentionCount);

/** Kept in the links, so opening a Conversation does not reset the list. */
const listQuery = computed(() => {
    const query: Record<string, number> = {};

    if (props.filters.attention) {
        query.attention = 1;
    }

    if (props.filters.unread) {
        query.unread = 1;
    }

    if (props.conversations.current_page > 1) {
        query.page = props.conversations.current_page;
    }

    return query;
});

type Filter = 'all' | 'unread' | 'attention';

const activeFilter = computed<Filter>(() => {
    if (props.filters.unread) {
        return 'unread';
    }

    return props.filters.attention ? 'attention' : 'all';
});

const { contentKey, contentClass } = useContentEnter(
    () => `${activeFilter.value}|${props.conversations.current_page}`,
);

const filterOptions = computed(
    (): { value: Filter; label: string; count?: number }[] => [
        { value: 'all', label: 'Todas' },
        { value: 'unread', label: 'Não lidas', count: props.unreadCount },
        {
            value: 'attention',
            label: 'Precisam de você',
            count: attentionCount.value,
        },
    ],
);

const emptyMessages: Record<Filter, string> = {
    all: 'Nenhuma conversa ainda.',
    unread: 'Nenhuma conversa não lida.',
    attention: 'Nenhuma conversa precisa de você.',
};

function visit(filter: Filter, pageNumber = 1) {
    router.get(
        props.activeId ? show.url(props.activeId) : index.url(),
        { page: pageNumber, ...(filter === 'all' ? {} : { [filter]: 1 }) },
        {
            only: ['conversations', 'unreadCount', 'filters'],
            preserveState: true,
            preserveScroll: true,
            replace: true,
            // A poll asked for with the old filter would put it back.
            onSuccess: () => router.cancelAll({ sync: false, prefetch: false }),
        },
    );
}
</script>

<template>
    <section
        class="flex min-h-0 flex-col overflow-hidden rounded-lg border border-border bg-card"
        aria-label="Lista de conversas"
    >
        <div class="flex flex-col gap-2.5 px-3.5 pt-3.5 pb-2.5">
            <div class="flex items-center gap-2">
                <SidebarTrigger class="-ml-1.5" />
                <h1 class="text-h2 text-foreground">Conversas</h1>
            </div>
            <div
                class="flex w-fit max-w-full flex-wrap gap-0.5 rounded-md bg-muted p-[3px]"
                role="group"
                aria-label="Filtrar conversas"
            >
                <button
                    v-for="option in filterOptions"
                    :key="option.value"
                    type="button"
                    class="min-h-9 rounded-md px-2 text-[13px] font-semibold whitespace-nowrap outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    :class="
                        activeFilter === option.value
                            ? 'bg-card text-foreground shadow-[0_0_0_1px_var(--input)]'
                            : 'text-muted-foreground hover:text-foreground'
                    "
                    :aria-pressed="activeFilter === option.value"
                    @click="visit(option.value)"
                >
                    {{ option.label }}
                    <template v-if="option.count">
                        {{ option.count }}
                    </template>
                </button>
            </div>
        </div>

        <div class="scrollbar-subtle min-h-0 flex-1 overflow-y-auto px-2 pb-2">
            <div :key="contentKey" :class="contentClass">
                <p
                    v-if="props.conversations.data.length === 0"
                    class="px-4 py-8 text-center text-sm text-muted-foreground"
                >
                    {{ emptyMessages[activeFilter] }}
                </p>
                <ul v-else class="flex flex-col gap-0.5">
                    <li
                        v-for="conversation in props.conversations.data"
                        :key="conversation.id"
                    >
                        <ConversationListRow
                            class="rounded-[10px]"
                            :conversation="conversation"
                            :time="conversation.last_message_at"
                            :active="conversation.id === props.activeId"
                            :query="listQuery"
                        >
                            <div class="flex items-center gap-2">
                                <ConversationMessagePreview
                                    class="min-w-0 flex-1"
                                    :class="{
                                        'font-semibold text-foreground':
                                            conversation.is_unread,
                                    }"
                                    :message="conversation.latest_message"
                                />
                                <template v-if="conversation.is_unread">
                                    <span
                                        class="size-2 shrink-0 rounded-full bg-primary"
                                        aria-hidden="true"
                                    />
                                    <span class="sr-only">Não lida</span>
                                </template>
                            </div>
                            <ConversationNeedsYouBadge
                                v-if="conversation.attention_request"
                                class="mt-1"
                                :title="conversation.attention_request.reason"
                            />
                        </ConversationListRow>
                    </li>
                </ul>
            </div>
        </div>

        <LeadsPagination
            v-if="props.conversations.last_page > 1"
            class="flex-wrap gap-2 border-t border-border p-3"
            :current-page="props.conversations.current_page"
            :last-page="props.conversations.last_page"
            @change="visit(activeFilter, $event)"
        />
    </section>
</template>
