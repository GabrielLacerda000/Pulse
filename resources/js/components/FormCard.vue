<script setup lang="ts">
import type { InertiaLinkProps } from '@inertiajs/vue3';
import { Link } from '@inertiajs/vue3';
import { X } from '@lucide/vue';

/**
 * Card holding one form: heading and close link on top, then the `<Form>` with
 * its fields and a `CardFooterBar`.
 */
defineProps<{
    title: string;
    description: string;
    /** Where closing the form leads, the same as cancelling it. */
    closeHref: NonNullable<InertiaLinkProps['href']>;
}>();
</script>

<template>
    <div
        class="mx-auto w-full overflow-hidden rounded-lg border bg-card shadow-[0_8px_24px_rgba(16,24,40,0.1)]"
    >
        <header
            class="flex items-start justify-between gap-4 border-b px-6 py-5"
        >
            <div class="flex min-w-0 flex-col gap-1">
                <h1 class="text-2xl leading-[30px] font-[650] tracking-tight">
                    {{ title }}
                </h1>
                <p class="text-sm text-muted-foreground">
                    {{ description }}
                </p>
            </div>
            <Link
                :href="closeHref"
                class="rounded-sm text-muted-foreground outline-none hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50"
                aria-label="Fechar"
            >
                <X class="size-5" aria-hidden="true" />
            </Link>
        </header>

        <slot />
    </div>
</template>
