<script setup lang="ts">
import {
    Handshake,
    Target,
    TrendingDown,
    TrendingUp,
    UserPlus,
    Users,
} from '@lucide/vue';
import { computed } from 'vue';
import type { DashboardMetric, DashboardOverview } from '@/types';

const props = defineProps<{
    metrics: DashboardOverview['metrics'];
    period: number;
}>();

const number = new Intl.NumberFormat('pt-BR', { maximumFractionDigits: 1 });

/**
 * The change against the previous period: in percentage points for a rate, in
 * percent for a count. Null when there is nothing to compare with.
 */
function change(metric: DashboardMetric, isRate: boolean): number | null {
    if (metric.previous === null) {
        return null;
    }

    if (isRate) {
        return metric.value - metric.previous;
    }

    return metric.previous === 0
        ? null
        : ((metric.value - metric.previous) / metric.previous) * 100;
}

const cards = computed(() =>
    [
        { key: 'total', label: 'Leads totais', icon: Users },
        { key: 'new', label: 'Novos leads', icon: UserPlus },
        { key: 'negotiating', label: 'Em negociação', icon: Handshake },
        { key: 'conversion', label: 'Taxa de conversão', icon: Target },
    ].map((card) => {
        const metric = props.metrics[card.key as keyof typeof props.metrics];
        const isRate = card.key === 'conversion';
        const delta = change(metric, isRate);

        return {
            ...card,
            value: number.format(metric.value) + (isRate ? '%' : ''),
            delta,
            deltaText:
                delta === null
                    ? null
                    : `${delta > 0 ? '+' : ''}${number.format(delta)}${isRate ? ' p.p.' : '%'}`,
        };
    }),
);
</script>

<template>
    <dl
        class="grid grid-cols-1 gap-2 sm:grid-cols-2 xl:grid-cols-4"
        aria-label="Indicadores"
    >
        <div
            v-for="card in cards"
            :key="card.key"
            class="flex flex-col gap-2 rounded-lg border bg-card p-4"
        >
            <dt
                class="flex items-center justify-between gap-2 text-sm text-muted-foreground"
            >
                {{ card.label }}
                <component
                    :is="card.icon"
                    class="size-5"
                    :stroke-width="1.75"
                    aria-hidden="true"
                />
            </dt>
            <dd class="text-[32px] leading-9 font-bold tracking-tight">
                {{ card.value }}
            </dd>
            <dd class="flex flex-wrap items-center gap-2 text-[13px]">
                <template v-if="card.delta !== null">
                    <span
                        :class="[
                            'inline-flex items-center gap-1 rounded-full px-2 py-0.5 font-semibold',
                            card.delta > 0 && 'bg-success-soft text-success',
                            card.delta < 0 && 'bg-danger-soft text-danger',
                            card.delta === 0 && 'bg-muted',
                        ]"
                    >
                        <TrendingUp
                            v-if="card.delta > 0"
                            class="size-3.5"
                            aria-hidden="true"
                        />
                        <TrendingDown
                            v-else-if="card.delta < 0"
                            class="size-3.5"
                            aria-hidden="true"
                        />
                        {{ card.deltaText }}
                    </span>
                    <span class="text-muted-foreground">
                        vs. {{ period }} dias antes
                    </span>
                </template>
                <span v-else class="text-muted-foreground">
                    Sem comparação ainda
                </span>
            </dd>
        </div>
    </dl>
</template>
