<script setup lang="ts">
import { computed } from 'vue';
import {
    LEAD_STATUS_BADGE_CLASSES,
    LEAD_STATUS_LABELS,
} from '@/constants/leadStatus';
import type { LeadStatus } from '@/types';

const props = defineProps<{
    status: LeadStatus;
}>();

const label = computed(() => LEAD_STATUS_LABELS[props.status]);
const badgeClass = computed(() => LEAD_STATUS_BADGE_CLASSES[props.status]);
</script>

<template>
    <span
        :class="[
            'inline-flex w-fit items-center gap-1.5 rounded-full px-2.5 py-0.5 text-[13px] leading-[18px] font-semibold whitespace-nowrap',
            badgeClass,
        ]"
    >
        <span class="size-[7px] rounded-full bg-current" aria-hidden="true" />
        {{ label }}
    </span>
</template>
