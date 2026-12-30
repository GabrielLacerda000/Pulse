<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Settings2, TriangleAlert } from '@lucide/vue';
import { computed, ref } from 'vue';
import FollowUpCadenceCard from '@/components/follow-ups/FollowUpCadenceCard.vue';
import FollowUpListItem from '@/components/follow-ups/FollowUpListItem.vue';
import FollowUpSendDialog from '@/components/follow-ups/FollowUpSendDialog.vue';
import PageFrame from '@/components/PageFrame.vue';
import SendProgressSummary from '@/components/SendProgressSummary.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { useFollowUpSelection } from '@/composables/useFollowUpSelection';
import { usePollWhile } from '@/composables/usePollWhile';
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
    wasSendInterruptedToday: boolean;
}>();

const breadcrumbs = [
    { title: 'Dashboard', href: dashboard() },
    { title: 'Follow-ups', href: index() },
];

defineOptions({
    layout: { panels: true },
});

const view = ref<'list' | 'cadence'>('list');

const overdueFollowUps = computed(() =>
    props.followUps.filter((followUp) => followUp.is_overdue),
);
const todayFollowUps = computed(() =>
    props.followUps.filter((followUp) => !followUp.is_overdue),
);
const groups = computed(() =>
    [
        { key: 'overdue', title: 'Atrasados', items: overdueFollowUps.value },
        { key: 'today', title: 'Hoje', items: todayFollowUps.value },
    ].filter((group) => group.items.length > 0),
);

const { selectedIds, allSelected, isSelected, toggle, toggleAll } =
    useFollowUpSelection(() => props.followUps);

const exceedsDailyLimit = computed(
    () => selectedIds.value.length > props.dailyLimit,
);

usePollWhile(() => props.blockedReason !== null, 5000, {
    only: [
        'followUps',
        'blockedReason',
        'runningBatch',
        'wasSendInterruptedToday',
    ],
});
</script>

<template>
    <Head title="Follow-ups" />

    <PageFrame
        :breadcrumbs="breadcrumbs"
        title="Follow-ups"
        description="Mensagens da cadência para hoje e em atraso"
    >
        <template #actions>
            <Button variant="outline" as-child>
                <Link :href="editCadence()">
                    <Settings2 class="size-4" />
                    Editar etapas
                </Link>
            </Button>
            <FollowUpSendDialog
                :lead-ids="selectedIds"
                :blocked-reason="blockedReason"
                :delay-seconds="delaySeconds"
            />
        </template>

        <Alert v-if="runningBatch">
            <AlertTitle>Envio em andamento</AlertTitle>
            <AlertDescription>
                <SendProgressSummary :progress="runningBatch" />
            </AlertDescription>
        </Alert>

        <Alert v-if="wasSendInterruptedToday" variant="destructive">
            <TriangleAlert />
            <AlertTitle>Envio interrompido</AlertTitle>
            <AlertDescription>
                O WhatsApp deixou de confirmar as mensagens. Confira no WhatsApp
                antes de enviar mais. O envio automático volta amanhã.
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
            class="rounded-lg border bg-card px-4 py-10 text-center text-sm text-muted-foreground"
        >
            Nenhum follow-up para hoje.
        </p>

        <Tabs v-else v-model="view" class="gap-4">
            <TabsList aria-label="Visualização dos follow-ups">
                <TabsTrigger value="list">Lista</TabsTrigger>
                <TabsTrigger value="cadence">Cadência</TabsTrigger>
            </TabsList>

            <TabsContent value="list" class="flex flex-col gap-5">
                <div class="flex items-center justify-between text-sm">
                    <span class="text-muted-foreground">
                        {{ selectedIds.length }} de {{ followUps.length }}
                        selecionados
                    </span>
                    <button
                        type="button"
                        class="min-h-8 cursor-pointer font-semibold text-action-text underline-offset-4 hover:underline"
                        @click="toggleAll"
                    >
                        {{
                            allSelected ? 'Desmarcar todos' : 'Selecionar todos'
                        }}
                    </button>
                </div>

                <section
                    v-for="group in groups"
                    :key="group.key"
                    class="flex flex-col gap-2"
                >
                    <h2 class="text-lg leading-6 font-[650] tracking-tight">
                        {{ group.title }}
                    </h2>
                    <ul class="overflow-hidden rounded-lg border bg-card">
                        <FollowUpListItem
                            v-for="followUp in group.items"
                            :key="followUp.lead_id"
                            :follow-up="followUp"
                            :selected="isSelected(followUp.lead_id)"
                            @toggle="
                                (checked) => toggle(followUp.lead_id, checked)
                            "
                        />
                    </ul>
                </section>
            </TabsContent>

            <TabsContent value="cadence">
                <ul class="flex flex-col gap-3">
                    <FollowUpCadenceCard
                        v-for="followUp in followUps"
                        :key="followUp.lead_id"
                        :follow-up="followUp"
                    />
                </ul>
            </TabsContent>
        </Tabs>
    </PageFrame>
</template>
