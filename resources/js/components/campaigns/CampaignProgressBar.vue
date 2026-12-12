<script setup lang="ts">
import { onUnmounted, ref } from 'vue';
import ProgressMeter from '@/components/ProgressMeter.vue';
import { progress as progressRoute } from '@/routes/campaigns';
import type { CampaignProgress } from '@/types';

const props = defineProps<{
    campaignId: number;
    initialProgress: CampaignProgress;
    pollIntervalMs?: number;
}>();

const emit = defineEmits<{
    update: [progress: CampaignProgress];
}>();

const progress = ref<CampaignProgress>(props.initialProgress);

const percentOf = (count: number) =>
    progress.value.total === 0 ? 0 : (count / progress.value.total) * 100;

// Skipped recipients are done with too, though nothing was sent to them.
const percentage = () =>
    Math.round(percentOf(progress.value.total - progress.value.pending));

let pollTimer: ReturnType<typeof setTimeout> | null = null;

async function poll() {
    try {
        const response = await fetch(
            progressRoute.url({ campaign: props.campaignId }),
            {
                headers: { Accept: 'application/json' },
            },
        );
        const data: CampaignProgress = await response.json();

        progress.value = data;
        emit('update', data);

        if (data.status !== 'running') {
            return;
        }
    } catch {
        // A transient network error shouldn't stop polling; try again next tick.
    }

    schedulePoll();
}

function schedulePoll() {
    pollTimer = setTimeout(poll, props.pollIntervalMs ?? 3000);
}

if (progress.value.status === 'running') {
    schedulePoll();
}

onUnmounted(() => {
    if (pollTimer) {
        clearTimeout(pollTimer);
    }
});
</script>

<template>
    <div class="flex flex-col gap-2">
        <div class="flex items-center justify-between gap-4 text-sm">
            <span class="font-semibold"
                >{{ progress.sent + progress.failed }} de
                {{ progress.total }} mensagens<template v-if="progress.skipped"
                    >, {{ progress.skipped }} ignoradas por opt-out</template
                ></span
            >
            <span class="text-muted-foreground">{{ percentage() }}%</span>
        </div>
        <ProgressMeter
            :value="percentOf(progress.sent)"
            :failed-value="percentOf(progress.failed)"
            label="Progresso da campanha"
            class="!h-3"
            :class="{ 'animate-pulse': progress.status === 'running' }"
        />
    </div>
</template>
