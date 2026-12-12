<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Check } from '@lucide/vue';
import { computed } from 'vue';
import ConversationAvatar from '@/components/conversations/ConversationAvatar.vue';
import FollowUpDueBadge from '@/components/follow-ups/FollowUpDueBadge.vue';
import { formatDay } from '@/composables/useCadenceSummary';
import { usePhoneMask } from '@/composables/usePhoneMask';
import { show as showLead } from '@/routes/leads';
import type { DueFollowUp } from '@/types';

const props = defineProps<{
    followUp: DueFollowUp;
}>();

const { formatPhoneDisplay } = usePhoneMask();

type StepState = 'done' | 'current' | 'upcoming';

const steps = computed(() =>
    Array.from({ length: props.followUp.total_steps }, (_, index) => {
        const number = index + 1;
        const state: StepState =
            number < props.followUp.step_number
                ? 'done'
                : number === props.followUp.step_number
                  ? 'current'
                  : 'upcoming';

        return { number, state };
    }),
);

const STATE_LABELS: Record<StepState, string> = {
    done: 'enviada',
    current: 'a enviar',
    upcoming: 'pendente',
};
</script>

<template>
    <li
        class="flex flex-col gap-4 rounded-lg border bg-card p-5 md:flex-row md:items-center md:gap-6"
    >
        <div class="flex min-w-0 items-center gap-3 md:w-60 md:shrink-0">
            <ConversationAvatar :name="followUp.company_name" />
            <div class="flex min-w-0 flex-col gap-1">
                <Link
                    :href="showLead(followUp.lead_id)"
                    class="truncate font-semibold hover:underline"
                >
                    {{ followUp.company_name }}
                </Link>
                <span class="text-sm text-muted-foreground">
                    {{ formatPhoneDisplay(followUp.phone) }}
                </span>
                <FollowUpDueBadge :follow-up="followUp" />
            </div>
        </div>

        <ol
            class="flex min-w-0 flex-1 items-start overflow-x-auto pb-1"
            :aria-label="`Cadência de ${followUp.company_name}`"
        >
            <li
                v-for="(step, index) in steps"
                :key="step.number"
                class="flex flex-1 items-start last:flex-none"
            >
                <div class="flex w-14 flex-col items-center gap-1.5">
                    <span
                        :class="[
                            'grid size-7 place-items-center rounded-full border-2 text-[13px] font-semibold',
                            step.state === 'done' &&
                                'border-primary bg-primary text-primary-foreground',
                            step.state === 'current' &&
                                'border-primary bg-card text-action-text ring-4 ring-accent',
                            step.state === 'upcoming' &&
                                'border-input bg-card text-muted-foreground',
                        ]"
                    >
                        <Check
                            v-if="step.state === 'done'"
                            class="size-4"
                            aria-hidden="true"
                        />
                        <template v-else>{{ step.number }}</template>
                    </span>
                    <span class="sr-only">
                        Etapa {{ step.number }}, {{ STATE_LABELS[step.state] }}
                    </span>
                    <span
                        class="text-center text-[13px] leading-4 text-muted-foreground"
                        aria-hidden="true"
                    >
                        <template v-if="step.state === 'current'">
                            {{ formatDay(followUp.due_on) }}
                        </template>
                    </span>
                </div>
                <span
                    v-if="index < steps.length - 1"
                    :class="[
                        'mt-3.5 h-0.5 min-w-4 flex-1 rounded-full',
                        step.state === 'done' ? 'bg-primary' : 'bg-border',
                    ]"
                    aria-hidden="true"
                />
            </li>
        </ol>
    </li>
</template>
