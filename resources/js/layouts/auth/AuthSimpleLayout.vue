<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import AppLogo from '@/components/AppLogo.vue';
import { home } from '@/routes';

defineProps<{
    title?: string;
    description?: string;
}>();
</script>

<template>
    <div
        class="flex min-h-svh flex-col items-center justify-center bg-background px-4 py-8"
    >
        <div class="flex w-full max-w-[420px] flex-col gap-5">
            <Link
                :href="home()"
                class="flex items-center self-center rounded-md outline-none focus-visible:ring-[3px] focus-visible:ring-ring"
            >
                <AppLogo />
            </Link>

            <main
                class="flex flex-col gap-4 rounded-lg border bg-card p-5 sm:p-7"
            >
                <div>
                    <h1 class="text-h2 break-words">{{ title }}</h1>
                    <p
                        v-if="description"
                        class="text-sm break-words text-muted-foreground"
                    >
                        {{ description }}
                    </p>
                </div>
                <slot />
            </main>
        </div>
    </div>
</template>
