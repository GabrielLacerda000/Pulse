<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import type { AgentWait } from '@/types';

const props = defineProps<{
    wait: AgentWait;
}>();

const RADIUS = 10;
const CIRCUMFERENCE = 2 * Math.PI * RADIUS;

const now = ref(Date.now());
let timer: ReturnType<typeof setInterval> | undefined;

/** Server minus browser clock, taken when the wait arrived. */
const clockOffset = computed(
    () => Date.parse(props.wait.serverNow) - Date.now(),
);

const startedAt = computed(() => Date.parse(props.wait.startedAt));
const dueAt = computed(() => Date.parse(props.wait.dueAt));
const serverTime = computed(() => now.value + clockOffset.value);

const remainingSeconds = computed(() =>
    Math.max(0, Math.ceil((dueAt.value - serverTime.value) / 1000)),
);

const isWriting = computed(() => serverTime.value >= dueAt.value);

const progress = computed(() => {
    const total = dueAt.value - startedAt.value;

    if (total <= 0) {
        return 1;
    }

    return Math.min(
        1,
        Math.max(0, (serverTime.value - startedAt.value) / total),
    );
});

const dashOffset = computed(() => CIRCUMFERENCE * (1 - progress.value));

function tick() {
    now.value = Date.now();
}

onMounted(() => {
    timer = setInterval(tick, 200);
});

onBeforeUnmount(() => clearInterval(timer));

// A new message restarts the wait: snap to the new clock at once.
watch(() => props.wait, tick);
</script>

<template>
    <div
        class="flex items-center gap-3 rounded-xl border border-border px-4 py-3 text-sm text-muted-foreground"
        role="status"
        aria-live="polite"
    >
        <svg
            viewBox="0 0 24 24"
            class="size-6 shrink-0 -rotate-90"
            :class="{ 'animate-spin': isWriting }"
            aria-hidden="true"
        >
            <circle
                cx="12"
                cy="12"
                :r="RADIUS"
                fill="none"
                stroke="currentColor"
                stroke-width="2.5"
                class="text-border"
            />
            <circle
                cx="12"
                cy="12"
                :r="RADIUS"
                fill="none"
                stroke="currentColor"
                stroke-width="2.5"
                stroke-linecap="round"
                class="text-primary"
                :stroke-dasharray="CIRCUMFERENCE"
                :stroke-dashoffset="
                    isWriting ? CIRCUMFERENCE * 0.75 : dashOffset
                "
            />
        </svg>

        <span v-if="isWriting">O agente está escrevendo…</span>
        <span v-else>
            O agente responde em {{ remainingSeconds }}s. Uma nova mensagem do
            lead reinicia a espera.
        </span>
    </div>
</template>
