<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { CalendarClock } from '@lucide/vue';
import DashboardSection from '@/components/dashboard/DashboardSection.vue';
import FollowUpDueBadge from '@/components/follow-ups/FollowUpDueBadge.vue';
import { Button } from '@/components/ui/button';
import { index } from '@/routes/follow-ups';
import { show as showLead } from '@/routes/leads';
import type { DueFollowUp } from '@/types';

defineProps<{
    followUps: DueFollowUp[];
}>();
</script>

<template>
    <DashboardSection
        title="Follow-ups para hoje e em atraso"
        description="Próximas etapas das cadências"
        :icon="CalendarClock"
        :count="followUps.length"
        empty-message="Nenhum follow-up para hoje."
    >
        <template #action>
            <Button as-child variant="outline" size="sm">
                <Link :href="index()">Enviar follow-ups</Link>
            </Button>
        </template>

        <li
            v-for="followUp in followUps"
            :key="followUp.lead_id"
            class="flex flex-wrap items-center justify-between gap-2 px-3 py-2.5 text-sm"
        >
            <div class="min-w-0">
                <Link
                    :href="showLead(followUp.lead_id)"
                    class="font-medium hover:underline"
                >
                    {{ followUp.company_name }}
                </Link>
                <p class="text-muted-foreground">
                    Etapa {{ followUp.step_number }} de
                    {{ followUp.total_steps }}
                </p>
            </div>
            <FollowUpDueBadge :follow-up="followUp" />
        </li>
    </DashboardSection>
</template>
