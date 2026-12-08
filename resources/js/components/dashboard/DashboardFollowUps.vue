<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import DashboardSection from '@/components/dashboard/DashboardSection.vue';
import { Badge } from '@/components/ui/badge';
import { formatDay } from '@/composables/useCadenceSummary';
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
        :count="followUps.length"
        empty-message="Nenhum follow-up para hoje."
    >
        <template #action>
            <Link :href="index()" class="text-sm font-medium hover:underline">
                Enviar follow-ups
            </Link>
        </template>

        <li
            v-for="followUp in followUps"
            :key="followUp.lead_id"
            class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 text-sm"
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
            <Badge :variant="followUp.is_overdue ? 'destructive' : 'secondary'">
                {{
                    followUp.is_overdue
                        ? `Atrasado desde ${formatDay(followUp.due_on)}`
                        : 'Para hoje'
                }}
            </Badge>
        </li>
    </DashboardSection>
</template>
