<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Badge } from '@/components/ui/badge';
import { Checkbox } from '@/components/ui/checkbox';
import { usePhoneMask } from '@/composables/usePhoneMask';
import { show as showLead } from '@/routes/leads';
import type { DueFollowUp } from '@/types';

defineProps<{
    followUp: DueFollowUp;
    selected: boolean;
}>();

const emit = defineEmits<{
    toggle: [checked: boolean];
}>();

const { formatPhoneDisplay } = usePhoneMask();

function formatDay(value: string): string {
    return value.split('-').reverse().join('/');
}
</script>

<template>
    <li
        class="flex items-start gap-3 border-b border-border/60 p-4 last:border-b-0"
    >
        <Checkbox
            class="mt-0.5"
            :aria-label="`Enviar para ${followUp.company_name}`"
            :model-value="selected"
            @update:model-value="(checked) => emit('toggle', checked === true)"
        />
        <div class="flex min-w-0 flex-1 flex-col gap-2">
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm">
                <Link
                    :href="showLead(followUp.lead_id)"
                    class="font-medium hover:underline"
                >
                    {{ followUp.company_name }}
                </Link>
                <span class="text-muted-foreground">
                    {{ formatPhoneDisplay(followUp.phone) }}
                </span>
                <span class="text-muted-foreground">
                    Etapa {{ followUp.step_number }} de
                    {{ followUp.total_steps }}
                </span>
                <Badge
                    :variant="followUp.is_overdue ? 'destructive' : 'secondary'"
                >
                    {{
                        followUp.is_overdue
                            ? `Atrasado desde ${formatDay(followUp.due_on)}`
                            : 'Para hoje'
                    }}
                </Badge>
            </div>
            <p
                class="rounded-lg bg-muted px-3 py-2 text-sm break-words whitespace-pre-wrap"
            >
                {{ followUp.content }}
            </p>
        </div>
    </li>
</template>
