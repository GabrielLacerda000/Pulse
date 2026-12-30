<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Send } from '@lucide/vue';
import { computed } from 'vue';
import ProgressMeter from '@/components/ProgressMeter.vue';
import SendProgressSummary from '@/components/SendProgressSummary.vue';
import { show as showCampaign } from '@/routes/campaigns';
import { index as followUpsIndex } from '@/routes/follow-ups';
import type { RunningSend } from '@/types';

const props = defineProps<{
    runningSend: RunningSend | null;
}>();

const percentage = computed(() => {
    const send = props.runningSend;

    return send?.total
        ? Math.round(((send.total - send.pending) / send.total) * 100)
        : 0;
});
</script>

<template>
    <section class="flex items-center gap-3 rounded-lg border bg-card p-4">
        <span
            class="flex size-9 shrink-0 items-center justify-center rounded-full bg-accent text-action-text"
        >
            <Send class="size-[18px]" :stroke-width="1.75" aria-hidden="true" />
        </span>
        <div class="flex min-w-0 flex-1 flex-col gap-1">
            <h3 class="text-base font-semibold">Envio em andamento</h3>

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
                <ProgressMeter :value="percentage" label="Progresso do envio" />
                <p class="text-sm text-muted-foreground">
                    <SendProgressSummary :progress="runningSend" />
                </p>
            </template>
        </div>
    </section>
</template>
