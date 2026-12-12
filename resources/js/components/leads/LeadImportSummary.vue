<script setup lang="ts">
import { TriangleAlert } from '@lucide/vue';
import { computed } from 'vue';
import type { LeadImportPreview } from '@/types';

const props = defineProps<{
    preview: LeadImportPreview;
}>();

const counters = computed(() => [
    {
        value: props.preview.new,
        label: props.preview.new === 1 ? 'novo' : 'novos',
        isAlert: false,
    },
    {
        value: props.preview.duplicated,
        label:
            props.preview.duplicated === 1
                ? 'duplicado, será atualizado'
                : 'duplicados, serão atualizados',
        isAlert: false,
    },
    {
        value: props.preview.invalid,
        label:
            props.preview.invalid === 1
                ? 'inválido, ficará de fora'
                : 'inválidos, ficarão de fora',
        isAlert: props.preview.invalid > 0,
    },
]);
</script>

<template>
    <div class="flex flex-col gap-4 px-4 py-5 md:px-6">
        <p class="font-semibold">
            {{ preview.total }}
            {{
                preview.total === 1
                    ? 'linha encontrada na planilha'
                    : 'linhas encontradas na planilha'
            }}
        </p>
        <ul class="grid gap-3 sm:grid-cols-3 sm:gap-4">
            <li
                v-for="counter in counters"
                :key="counter.label"
                :class="[
                    'flex items-baseline gap-2 rounded-lg border p-4 sm:flex-col sm:gap-1',
                    counter.isAlert && 'border-destructive text-destructive',
                ]"
            >
                <span class="flex items-center gap-2 text-[32px] font-bold">
                    {{ counter.value }}
                    <TriangleAlert
                        v-if="counter.isAlert"
                        class="size-5"
                        :stroke-width="1.75"
                        aria-hidden="true"
                    />
                </span>
                <span
                    :class="[
                        'text-sm',
                        !counter.isAlert && 'text-muted-foreground',
                    ]"
                >
                    {{ counter.label }}
                </span>
            </li>
        </ul>
    </div>
</template>
