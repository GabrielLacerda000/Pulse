<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import AppearanceTabs from '@/components/AppearanceTabs.vue';
import SettingsCard from '@/components/SettingsCard.vue';
import { dashboard } from '@/routes';
import { edit } from '@/routes/appearance';

defineOptions({
    layout: {
        panels: true,
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Aparência', href: edit() },
        ],
    },
});
</script>

<template>
    <Head title="Aparência" />

    <SettingsCard title="Aparência" description="Escolha o tema da sua conta">
        <AppearanceTabs />
    </SettingsCard>
</template>
