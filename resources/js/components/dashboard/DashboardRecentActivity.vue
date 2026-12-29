<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { MessageCircle, Send, UserPlus } from '@lucide/vue';
import { relativeTime } from '@/lib/relativeTime';
import { show } from '@/routes/leads';
import type { DashboardActivity } from '@/types';

defineProps<{
    activities: DashboardActivity[];
}>();

const kinds = {
    lead_created: { label: 'Lead criado', icon: UserPlus },
    message_sent: { label: 'Mensagem enviada', icon: Send },
    reply_received: { label: 'Resposta recebida', icon: MessageCircle },
};
</script>

<template>
    <p v-if="!activities.length" class="text-sm text-muted-foreground">
        Nada aconteceu ainda.
    </p>
    <ul v-else class="flex flex-col gap-4">
        <li
            v-for="activity in activities"
            :key="`${activity.type}-${activity.lead_id}`"
            class="flex items-center gap-3 text-sm"
        >
            <span
                class="flex size-9 shrink-0 items-center justify-center rounded-full bg-accent text-action-text"
            >
                <component
                    :is="kinds[activity.type].icon"
                    class="size-[18px]"
                    :stroke-width="1.75"
                    aria-hidden="true"
                />
            </span>
            <div class="min-w-0 flex-1">
                <p class="font-semibold">{{ kinds[activity.type].label }}</p>
                <Link
                    :href="show(activity.lead_id)"
                    class="block truncate text-muted-foreground hover:underline"
                >
                    {{ activity.company_name }}
                </Link>
            </div>
            <time
                :datetime="activity.occurred_at"
                class="shrink-0 text-[13px] text-muted-foreground"
            >
                {{ relativeTime(activity.occurred_at) }}
            </time>
        </li>
    </ul>
</template>
