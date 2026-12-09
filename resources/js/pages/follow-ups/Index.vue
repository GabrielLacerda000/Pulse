<script setup lang="ts">
import { Head, Link, usePoll } from '@inertiajs/vue3';
import { Settings2, TriangleAlert } from '@lucide/vue';
import { computed, watch } from 'vue';
import FollowUpListItem from '@/components/follow-ups/FollowUpListItem.vue';
import FollowUpSendDialog from '@/components/follow-ups/FollowUpSendDialog.vue';
import Heading from '@/components/Heading.vue';
import SendProgressSummary from '@/components/SendProgressSummary.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { useFollowUpSelection } from '@/composables/useFollowUpSelection';
import { dashboard } from '@/routes';
import { edit as editCadence } from '@/routes/cadence';
import { index } from '@/routes/follow-ups';
import type { DelaySeconds, DueFollowUp, FollowUpBatchProgress } from '@/types';

const props = defineProps<{
    followUps: DueFollowUp[];
    dailyLimit: number;
    delaySeconds: DelaySeconds;
    blockedReason: string | null;
    runningBatch: FollowUpBatchProgress | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Follow-ups', href: index() },
        ],
    },
});

const { selectedIds, allSelected, isSelected, toggle, toggleAll } =
    useFollowUpSelection(() => props.followUps);

const exceedsDailyLimit = computed(
    () => selectedIds.value.length > props.dailyLimit,
);

const { start, stop } = usePoll(
    5000,
    { only: ['followUps', 'blockedReason', 'runningBatch'] },
    { autoStart: false },
);

watch(
    () => props.blockedReason !== null,
    (isBlocked) => (isBlocked ? start() : stop()),
    { immediate: true },
);
</script>

<template>
    <div class="flex flex-col gap-6 p-6">
        <Head title="Follow-ups" />

        <div class="flex flex-wrap items-center justify-between gap-4">
            <Heading
                title="Follow-ups"
                description="Mensagens da cadência para hoje e em atraso"
            />
            <div class="flex flex-wrap items-center gap-2">
                <Button variant="outline" as-child>
                    <Link :href="editCadence()">
                        <Settings2 class="size-4" />
                        Cadência
                    </Link>
                </Button>
                <FollowUpSendDialog
                    :lead-ids="selectedIds"
                    :blocked-reason="blockedReason"
                    :delay-seconds="delaySeconds"
                />
            </div>
        </div>

        <Alert v-if="runningBatch">
            <AlertTitle>Envio em andamento</AlertTitle>
            <AlertDescription>
                <SendProgressSummary :progress="runningBatch" />
            </AlertDescription>
        </Alert>

        <Alert v-if="exceedsDailyLimit" variant="destructive">
            <TriangleAlert />
            <AlertTitle>Acima do limite diário</AlertTitle>
            <AlertDescription>
                Você selecionou {{ selectedIds.length }} mensagens e o limite
                diário é {{ dailyLimit }}. Enviar muitas de uma vez aumenta o
                risco de bloqueio do número.
            </AlertDescription>
        </Alert>

        <p
            v-if="followUps.length === 0"
            class="rounded-xl border border-border px-4 py-8 text-center text-sm text-muted-foreground"
        >
            Nenhum follow-up para hoje.
        </p>

        <div v-else class="flex flex-col gap-2">
            <div class="flex items-center justify-between text-sm">
                <span class="text-muted-foreground">
                    {{ selectedIds.length }} de {{ followUps.length }}
                    selecionados
                </span>
                <button
                    type="button"
                    class="cursor-pointer text-muted-foreground hover:text-foreground"
                    @click="toggleAll"
                >
                    {{ allSelected ? 'Desmarcar todos' : 'Selecionar todos' }}
                </button>
            </div>

            <ul class="rounded-xl border border-border">
                <FollowUpListItem
                    v-for="followUp in followUps"
                    :key="followUp.lead_id"
                    :follow-up="followUp"
                    :selected="isSelected(followUp.lead_id)"
                    @toggle="(checked) => toggle(followUp.lead_id, checked)"
                />
            </ul>
        </div>
    </div>
</template>
