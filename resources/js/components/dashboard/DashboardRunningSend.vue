<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { Progress } from '@/components/ui/progress';
import { show as showCampaign } from '@/routes/campaigns';
import { index as followUpsIndex } from '@/routes/follow-ups';
import type { RunningSend } from '@/types';

const props = defineProps<{
    runningSend: RunningSend | null;
}>();

const processed = computed(() =>
    props.runningSend ? props.runningSend.total - props.runningSend.pending : 0,
);

const percentage = computed(() =>
    props.runningSend?.total
        ? Math.round((processed.value / props.runningSend.total) * 100)
        : 0,
);
</script>

<template>
    <section class="flex flex-col gap-2 rounded-xl border border-border p-4">
        <h2 class="text-sm font-semibold">Envio em andamento</h2>

        <p v-if="!runningSend" class="text-sm text-muted-foreground">
            Nenhum envio em andamento.
        </p>

        <template v-else>
            <Link
                :href="
                    runningSend.campaign_id
                        ? showCampaign(runningSend.campaign_id)
                        : followUpsIndex()
                "
                class="text-sm font-medium hover:underline"
            >
                {{
                    runningSend.type === 'campaign'
                        ? `Campanha ${runningSend.campaign_name}`
                        : 'Envio de follow-ups'
                }}
            </Link>
            <Progress :model-value="percentage" />
            <p class="text-sm text-muted-foreground">
                {{ processed }} de {{ runningSend.total }} processados ({{
                    runningSend.sent
                }}
                enviados, {{ runningSend.failed }} com falha)
            </p>
        </template>
    </section>
</template>
