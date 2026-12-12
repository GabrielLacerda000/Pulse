<script setup lang="ts">
import { Monitor, Moon, Sun } from '@lucide/vue';
import { useAppearance } from '@/composables/useAppearance';

const { appearance, updateAppearance } = useAppearance();

const tabs = [
    { value: 'light', Icon: Sun, label: 'Claro' },
    { value: 'dark', Icon: Moon, label: 'Escuro' },
    { value: 'system', Icon: Monitor, label: 'Sistema' },
] as const;
</script>

<template>
    <div
        class="flex w-full gap-1 rounded-full border border-input bg-muted p-1 sm:w-fit"
        role="group"
        aria-label="Tema"
    >
        <button
            v-for="{ value, Icon, label } in tabs"
            :key="value"
            type="button"
            :aria-pressed="appearance === value"
            @click="updateAppearance(value)"
            class="inline-flex min-h-11 flex-1 items-center justify-center gap-1.5 rounded-full px-2 text-sm font-semibold transition-colors outline-none focus-visible:ring-2 focus-visible:ring-ring sm:flex-none sm:px-4"
            :class="
                appearance === value
                    ? 'bg-card text-action-text shadow-xs'
                    : 'text-muted-foreground hover:text-foreground'
            "
        >
            <component
                :is="Icon"
                class="size-[18px]"
                :stroke-width="1.75"
                aria-hidden="true"
            />
            {{ label }}
        </button>
    </div>
</template>
