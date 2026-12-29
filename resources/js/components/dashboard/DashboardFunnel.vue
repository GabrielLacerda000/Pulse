<script setup lang="ts">
import { computed } from 'vue';
import type { DashboardOverview } from '@/types';

const props = defineProps<{
    funnel: DashboardOverview['funnel'];
}>();

const stages = computed(() => {
    const largest = Math.max(1, ...Object.values(props.funnel));

    return [
        { key: 'new', label: 'Novos', color: 'bg-stage-novo' },
        { key: 'contacted', label: 'Contatados', color: 'bg-stage-contatado' },
        {
            key: 'negotiating',
            label: 'Em negociação',
            color: 'bg-stage-conversa',
        },
        { key: 'won', label: 'Ganhos', color: 'bg-stage-ganho' },
    ].map((stage) => {
        const count = props.funnel[stage.key as keyof typeof props.funnel];

        return { ...stage, count, width: `${(count / largest) * 100}%` };
    });
});
</script>

<template>
    <ul class="flex flex-col gap-4">
        <li
            v-for="stage in stages"
            :key="stage.key"
            class="flex flex-col gap-2"
        >
            <div class="flex items-center justify-between text-sm">
                <span>{{ stage.label }}</span>
                <span class="font-semibold">{{ stage.count }}</span>
            </div>
            <div class="h-2 rounded-full bg-muted" aria-hidden="true">
                <div
                    :class="['h-full rounded-full', stage.color]"
                    :style="{ width: stage.width }"
                />
            </div>
        </li>
    </ul>
</template>
