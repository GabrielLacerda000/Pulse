<script setup lang="ts">
import type { Component } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';

defineProps<{
    title: string;
    description: string;
    icon: Component;
}>();
</script>

<template>
    <Sheet>
        <Tooltip>
            <TooltipTrigger as-child>
                <SheetTrigger as-child>
                    <Button variant="ghost" size="icon" :aria-label="title">
                        <component :is="icon" />
                    </Button>
                </SheetTrigger>
            </TooltipTrigger>
            <TooltipContent>{{ title }}</TooltipContent>
        </Tooltip>

        <SheetContent class="gap-0">
            <SheetHeader>
                <SheetTitle>{{ title }}</SheetTitle>
                <SheetDescription>{{ description }}</SheetDescription>
            </SheetHeader>
            <div class="flex flex-col gap-4 overflow-y-auto px-4 pb-4">
                <slot />
            </div>
        </SheetContent>
    </Sheet>
</template>
