<script setup lang="ts">
import { Deferred, Link } from '@inertiajs/vue3';
import { Skeleton } from '@/components/ui/skeleton';
import {
    WHATSAPP_STATUS_DOT_CLASSES,
    WHATSAPP_STATUS_LABELS,
} from '@/constants/whatsAppStatus';
import { show } from '@/routes/whatsapp';
import type { WhatsAppStatus } from '@/types';

defineProps<{
    /** Undefined while loading, null when the gateway cannot tell. */
    whatsapp?: WhatsAppStatus | null;
}>();
</script>

<template>
    <section class="flex flex-col gap-2 rounded-xl border border-border p-4">
        <div class="flex items-center justify-between gap-2">
            <h2 class="text-sm font-semibold">WhatsApp</h2>
            <Link :href="show()" class="text-sm font-medium hover:underline">
                Gerenciar conexão
            </Link>
        </div>

        <Deferred data="whatsapp">
            <template #fallback>
                <Skeleton class="h-5 w-40" />
            </template>

            <p class="flex items-center gap-2 text-sm">
                <span
                    class="size-2.5 shrink-0 rounded-full"
                    :class="
                        whatsapp
                            ? WHATSAPP_STATUS_DOT_CLASSES[whatsapp.status]
                            : 'bg-destructive'
                    "
                />
                {{
                    whatsapp
                        ? WHATSAPP_STATUS_LABELS[whatsapp.status]
                        : 'Não foi possível consultar a conexão'
                }}
            </p>
        </Deferred>
    </section>
</template>
