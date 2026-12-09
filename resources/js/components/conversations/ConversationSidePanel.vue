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

defineProps<{
    title: string;
    description: string;
    icon: Component;
}>();
</script>

<template>
    <Sheet>
        <SheetTrigger as-child>
            <Button variant="outline" size="sm" class="rounded-full">
                <component :is="icon" />
                {{ title }}
            </Button>
        </SheetTrigger>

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
