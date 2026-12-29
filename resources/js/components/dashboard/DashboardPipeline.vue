<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { MessageCircle, Send, UserPlus } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { getInitials } from '@/composables/useInitials';
import {
    LEAD_STATUS_BADGE_CLASSES,
    LEAD_STATUS_LABELS,
} from '@/constants/leadStatus';
import { relativeTime } from '@/lib/relativeTime';
import { show } from '@/routes/leads';
import { index as pipelineIndex } from '@/routes/pipeline';
import type { DashboardPipelineColumn } from '@/types';

const props = defineProps<{
    columns: DashboardPipelineColumn[];
}>();

const total = computed(() =>
    props.columns.reduce((sum, column) => sum + column.total, 0),
);

const messageIcons = {
    inbound: { icon: MessageCircle, label: 'Respondeu' },
    outbound: { icon: Send, label: 'Mensagem enviada' },
    none: { icon: UserPlus, label: 'Criado' },
};
</script>

<template>
    <section
        class="flex flex-col gap-3 rounded-lg border bg-card p-4"
        aria-labelledby="dashboard-pipeline"
    >
        <header class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 id="dashboard-pipeline" class="text-base font-semibold">
                    Pipeline comercial
                </h2>
                <p class="text-sm text-muted-foreground">
                    {{ total }}
                    {{ total === 1 ? 'lead' : 'leads' }} em andamento
                </p>
            </div>
            <Button as-child variant="outline" size="sm">
                <Link :href="pipelineIndex()">Ver pipeline</Link>
            </Button>
        </header>

        <div class="flex gap-2 overflow-x-auto pb-1">
            <div
                v-for="column in columns"
                :key="column.status"
                class="flex min-w-52 flex-1 flex-col gap-2 rounded-lg bg-muted p-2"
            >
                <h3 class="flex items-center justify-between gap-2 px-1">
                    <span
                        :class="[
                            'rounded-full px-2.5 py-0.5 text-[13px] font-semibold',
                            LEAD_STATUS_BADGE_CLASSES[column.status],
                        ]"
                    >
                        {{ LEAD_STATUS_LABELS[column.status] }}
                    </span>
                    <span class="text-[13px] text-muted-foreground">
                        {{ column.total }}
                    </span>
                </h3>

                <p
                    v-if="!column.leads.length"
                    class="px-1 py-4 text-center text-[13px] text-muted-foreground"
                >
                    Nenhum lead.
                </p>

                <Link
                    v-for="lead in column.leads"
                    :key="lead.id"
                    :href="show(lead.id)"
                    class="flex flex-col gap-2 rounded-lg border bg-card p-2.5 hover:border-border-strong"
                >
                    <span class="flex items-center gap-2">
                        <span
                            class="flex size-8 shrink-0 items-center justify-center rounded-full bg-accent text-[13px] font-semibold text-action-text"
                            aria-hidden="true"
                        >
                            {{ getInitials(lead.company_name) }}
                        </span>
                        <span class="min-w-0">
                            <span class="block truncate text-sm font-semibold">
                                {{ lead.company_name }}
                            </span>
                            <span
                                v-if="lead.detail"
                                class="block truncate text-[13px] text-muted-foreground"
                            >
                                {{ lead.detail }}
                            </span>
                        </span>
                    </span>
                    <span
                        class="flex items-center gap-1.5 text-[13px] text-muted-foreground"
                    >
                        <component
                            :is="messageIcons[lead.direction ?? 'none'].icon"
                            class="size-3.5"
                            aria-hidden="true"
                        />
                        <span class="sr-only">
                            {{ messageIcons[lead.direction ?? 'none'].label }}
                        </span>
                        {{ relativeTime(lead.last_activity_at) }}
                    </span>
                </Link>
            </div>
        </div>
    </section>
</template>
