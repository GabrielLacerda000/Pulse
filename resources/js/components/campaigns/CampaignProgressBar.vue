<script setup lang="ts">
import ProgressMeter from '@/components/ProgressMeter.vue';
import type { CampaignProgress } from '@/types';

const props = defineProps<{
    progress: CampaignProgress;
}>();

const percentOf = (count: number) =>
    props.progress.total === 0 ? 0 : (count / props.progress.total) * 100;

// Skipped recipients are done with too, though nothing was sent to them.
const percentage = () =>
    Math.round(percentOf(props.progress.total - props.progress.pending));
</script>

<template>
    <div class="flex flex-col gap-2">
        <div class="flex items-center justify-between gap-4 text-sm">
            <span class="font-semibold"
                >{{ progress.sent + progress.failed + progress.unconfirmed }} de
                {{ progress.total }} mensagens<template
                    v-if="progress.unconfirmed"
                    >, {{ progress.unconfirmed }} não confirmadas</template
                ><template v-if="progress.skipped > progress.repeated"
                    >, {{ progress.skipped - progress.repeated }}
                    {{
                        progress.skipped - progress.repeated === 1
                            ? 'ignorada'
                            : 'ignoradas'
                    }}
                    por opt-out</template
                ><template v-if="progress.repeated"
                    >, {{ progress.repeated }}
                    {{ progress.repeated === 1 ? 'ignorada' : 'ignoradas' }}
                    por número repetido</template
                ></span
            >
            <span class="text-muted-foreground">{{ percentage() }}%</span>
        </div>
        <ProgressMeter
            :value="percentOf(progress.sent + progress.unconfirmed)"
            :failed-value="percentOf(progress.failed)"
            label="Progresso da campanha"
            class="!h-3"
            :class="{ 'animate-pulse': progress.status === 'running' }"
        />
    </div>
</template>
