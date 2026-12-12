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
    filters: { attention: boolean };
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

    if (props.conversations.current_page > 1) {
        query.page = props.conversations.current_page;
    }

    return query;
});

const { contentKey, contentClass } = useContentEnter(
    () => `${props.filters.attention}|${props.conversations.current_page}`,
);

const filterOptions = [
    { label: 'Todas', attention: false },
    { label: 'Precisam de você', attention: true },
];

function visit(attention: boolean, pageNumber = 1) {
    router.get(
        props.activeId ? show.url(props.activeId) : index.url(),
        { page: pageNumber, ...(attention ? { attention: 1 } : {}) },
        {
            only: ['conversations', 'filters'],
            preserveState: true,
            preserveScroll: true,
            replace: true,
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
                class="flex w-fit max-w-full gap-0.5 rounded-md bg-muted p-[3px]"
                role="group"
                aria-label="Filtrar conversas"
            >
                <button
                    v-for="option in filterOptions"
                    :key="option.label"
                    type="button"
                    class="min-h-9 rounded-md px-3 text-sm font-semibold whitespace-nowrap outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    :class="
                        props.filters.attention === option.attention
                            ? 'bg-card text-foreground shadow-[0_0_0_1px_var(--input)]'
                            : 'text-muted-foreground hover:text-foreground'
                    "
                    :aria-pressed="props.filters.attention === option.attention"
                    @click="visit(option.attention)"
                >
                    {{ option.label }}
                    <template v-if="option.attention && attentionCount">
                        {{ attentionCount }}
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
                    {{
                        props.filters.attention
                            ? 'Nenhuma conversa precisa de você.'
                            : 'Nenhuma conversa ainda.'
                    }}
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
                            <ConversationMessagePreview
                                :message="conversation.latest_message"
                            />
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
            @change="visit(props.filters.attention, $event)"
        />
    </section>
</template>
