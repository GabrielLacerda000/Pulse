<script setup lang="ts">
import { computed, ref } from 'vue';
import type { DashboardOverview } from '@/types';

const props = defineProps<{
    series: DashboardOverview['series'];
}>();

const WIDTH = 600;
const HEIGHT = 200;
const Y_STEPS = 4;

const lines = [
    { key: 'new', label: 'Novos leads', color: 'var(--action)' },
    { key: 'contacted', label: 'Contatados', color: 'var(--stage-proposta)' },
] as const;

const dayFormatter = new Intl.DateTimeFormat('pt-BR', {
    day: 'numeric',
    month: 'short',
    timeZone: 'UTC',
});

const formatDay = (date: string): string => dayFormatter.format(new Date(date));

/** The top of the axis: a multiple of the step count, so ticks are whole. */
const max = computed(() => {
    const highest = Math.max(
        1,
        ...props.series.map((day) => Math.max(day.new, day.contacted)),
    );

    return Math.ceil(highest / Y_STEPS) * Y_STEPS;
});

const ticks = computed(() =>
    Array.from(
        { length: Y_STEPS + 1 },
        (_, step) => (max.value / Y_STEPS) * (Y_STEPS - step),
    ),
);

const x = (index: number): number =>
    (index / Math.max(1, props.series.length - 1)) * WIDTH;
const y = (value: number): number => HEIGHT - (value / max.value) * HEIGHT;

const points = (key: 'new' | 'contacted'): string =>
    props.series.map((day, index) => `${x(index)},${y(day[key])}`).join(' ');

const dayLabels = computed(() => {
    const last = props.series.length - 1;

    return [0, 0.25, 0.5, 0.75, 1].map((share) =>
        formatDay(props.series[Math.round(last * share)].date),
    );
});

const activeIndex = ref<number | null>(null);

const active = computed(() => {
    if (activeIndex.value === null || !props.series[activeIndex.value]) {
        return null;
    }

    return {
        ...props.series[activeIndex.value],
        position: (x(activeIndex.value) / WIDTH) * 100,
    };
});

function pointAt(event: PointerEvent): void {
    const box = (event.currentTarget as HTMLElement).getBoundingClientRect();
    const share = (event.clientX - box.left) / box.width;

    activeIndex.value = Math.round(
        Math.min(1, Math.max(0, share)) * (props.series.length - 1),
    );
}

function step(days: number): void {
    const last = props.series.length - 1;

    activeIndex.value = Math.min(
        last,
        Math.max(0, (activeIndex.value ?? last) + days),
    );
}
</script>

<template>
    <div class="flex flex-col gap-3">
        <ul class="flex flex-wrap gap-4 text-[13px] text-muted-foreground">
            <li
                v-for="line in lines"
                :key="line.key"
                class="flex items-center gap-1.5"
            >
                <span
                    class="size-2 rounded-full"
                    :style="{ background: line.color }"
                    aria-hidden="true"
                />
                {{ line.label }}
            </li>
        </ul>

        <div class="flex gap-2">
            <div
                class="flex h-52 flex-col justify-between text-right text-[13px] leading-none text-muted-foreground"
                aria-hidden="true"
            >
                <span v-for="tick in ticks" :key="tick">{{ tick }}</span>
            </div>

            <div class="flex min-w-0 flex-1 flex-col gap-2">
                <div
                    class="relative h-52 touch-pan-y outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                    tabindex="0"
                    role="group"
                    aria-label="Gráfico por dia. Use as setas para ler cada dia."
                    @pointermove="pointAt"
                    @pointerleave="activeIndex = null"
                    @focus="step(0)"
                    @blur="activeIndex = null"
                    @keydown.left.prevent="step(-1)"
                    @keydown.right.prevent="step(1)"
                >
                    <svg
                        class="size-full overflow-visible"
                        :viewBox="`0 0 ${WIDTH} ${HEIGHT}`"
                        preserveAspectRatio="none"
                        aria-hidden="true"
                    >
                        <line
                            v-for="tick in ticks"
                            :key="tick"
                            x1="0"
                            :x2="WIDTH"
                            :y1="y(tick)"
                            :y2="y(tick)"
                            stroke="var(--border)"
                            vector-effect="non-scaling-stroke"
                        />
                        <line
                            v-if="active && activeIndex !== null"
                            :x1="x(activeIndex)"
                            :x2="x(activeIndex)"
                            y1="0"
                            :y2="HEIGHT"
                            stroke="var(--border-strong)"
                            vector-effect="non-scaling-stroke"
                        />
                        <polyline
                            v-for="line in lines"
                            :key="line.key"
                            :points="points(line.key)"
                            fill="none"
                            :stroke="line.color"
                            stroke-width="2"
                            stroke-linejoin="round"
                            stroke-linecap="round"
                            vector-effect="non-scaling-stroke"
                        />
                    </svg>

                    <div
                        v-if="active"
                        role="status"
                        class="pointer-events-none absolute top-0 z-10 rounded-md border bg-popover px-3 py-2 text-[13px] whitespace-nowrap shadow-[var(--shadow-overlay)]"
                        :style="{
                            left: `${active.position}%`,
                            transform: `translateX(-${active.position}%)`,
                        }"
                    >
                        <p class="font-semibold">
                            {{ formatDay(active.date) }}
                        </p>
                        <p v-for="line in lines" :key="line.key">
                            {{ line.label }}: {{ active[line.key] }}
                        </p>
                    </div>
                </div>

                <div
                    class="flex justify-between text-[13px] text-muted-foreground"
                    aria-hidden="true"
                >
                    <span v-for="(label, index) in dayLabels" :key="index">
                        {{ label }}
                    </span>
                </div>
            </div>
        </div>
    </div>
</template>
