<script setup lang="ts">
import { Button } from '@/components/ui/button';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';

/**
 * 40px icon action with a tooltip and an accessible name. Put the Lucide icon
 * in the default slot; use `as-child` to wrap a `Link`.
 */
withDefaults(
    defineProps<{
        label: string;
        asChild?: boolean;
        variant?: 'ghost' | 'outline' | 'secondary';
    }>(),
    { variant: 'ghost' },
);
</script>

<template>
    <Tooltip>
        <TooltipTrigger as-child>
            <Button
                :as-child="asChild"
                :variant="variant"
                size="icon-lg"
                :aria-label="label"
                :title="label"
                class="text-muted-foreground hover:text-foreground"
            >
                <slot />
            </Button>
        </TooltipTrigger>
        <TooltipContent>{{ label }}</TooltipContent>
    </Tooltip>
</template>
