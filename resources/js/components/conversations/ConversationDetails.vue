<script setup lang="ts">
import { ref } from 'vue';

const tabs = [
    { key: 'agent', label: 'Agente' },
    { key: 'contact', label: 'Contato' },
] as const;

const selected = ref<(typeof tabs)[number]['key']>('agent');
</script>

<template>
    <div class="flex min-h-0 flex-1 flex-col">
        <div
            class="flex min-h-[57px] shrink-0 gap-5 border-b border-border px-4"
            role="tablist"
        >
            <button
                v-for="tab in tabs"
                :key="tab.key"
                type="button"
                role="tab"
                class="border-b-2 px-0.5 text-sm font-semibold transition-colors duration-200 outline-none focus-visible:ring-2 focus-visible:ring-ring"
                :class="
                    selected === tab.key
                        ? 'border-foreground text-foreground'
                        : 'border-transparent text-muted-foreground hover:text-foreground'
                "
                :aria-selected="selected === tab.key"
                @click="selected = tab.key"
            >
                {{ tab.label }}
            </button>
        </div>

        <!--
            v-show: switching tabs must not discard an edited suggestion.
            The animation restarts each time a panel is displayed again.
        -->
        <div
            v-for="tab in tabs"
            v-show="selected === tab.key"
            :key="tab.key"
            role="tabpanel"
            class="scrollbar-subtle flex min-h-0 flex-1 animate-in flex-col gap-4 overflow-y-auto p-4 duration-300 ease-out fade-in-0 slide-in-from-bottom-2 motion-reduce:animate-none"
        >
            <slot :name="tab.key" />
        </div>
    </div>
</template>
