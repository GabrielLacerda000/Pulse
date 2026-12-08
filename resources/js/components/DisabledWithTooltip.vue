<script setup lang="ts">
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';

defineProps<{
    reason: string;
}>();
</script>

<template>
    <Tooltip>
        <!-- A disabled button gets no pointer events, so the wrapper does. -->
        <TooltipTrigger as-child>
            <span tabindex="0" class="inline-flex" :aria-label="reason">
                <slot />
            </span>
        </TooltipTrigger>
        <TooltipContent class="max-w-xs">{{ reason }}</TooltipContent>
    </Tooltip>
</template>
