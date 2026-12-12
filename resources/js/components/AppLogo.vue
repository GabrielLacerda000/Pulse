<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import AppLogoIcon from '@/components/AppLogoIcon.vue';

// Error responses that never reach the web middleware carry no shared props.
const name = usePage().props.name ?? 'Pulse';
</script>

<template>
    <AppLogoIcon class="size-8 shrink-0" />
    <span
        class="ml-1 truncate text-xl leading-none font-bold tracking-tight lowercase group-data-[collapsible=icon]:hidden"
    >
        {{ name }}
    </span>
</template>
