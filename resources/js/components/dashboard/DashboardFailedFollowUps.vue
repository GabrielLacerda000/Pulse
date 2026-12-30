<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { TriangleAlert } from '@lucide/vue';
import DashboardSection from '@/components/dashboard/DashboardSection.vue';
import { PULSE_WPP_ERROR_CODE_LABELS } from '@/constants/pulseWppErrorCode';
import { show as showLead } from '@/routes/leads';
import type { FailedFollowUp } from '@/types';

defineProps<{
    followUps: FailedFollowUp[];
}>();
</script>

<template>
    <DashboardSection
        title="Follow-ups com falha"
        description="Envios que não saíram"
        tone="danger"
        :icon="TriangleAlert"
        :count="followUps.length"
        empty-message="Nenhuma falha pendente."
    >
        <li
            v-for="followUp in followUps"
            :key="followUp.id"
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
                    Etapa {{ followUp.step_number }}
                </p>
            </div>
            <span class="font-medium text-danger">
                {{
                    followUp.error_code
                        ? PULSE_WPP_ERROR_CODE_LABELS[followUp.error_code]
                        : 'Falha no envio'
                }}
            </span>
        </li>
    </DashboardSection>
</template>
