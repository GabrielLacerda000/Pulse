<script setup lang="ts">
import { Deferred, Link } from '@inertiajs/vue3';
import { MessageCircle } from '@lucide/vue';
import { Button } from '@/components/ui/button';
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
    <section
        class="flex flex-wrap items-center gap-3 rounded-lg border bg-card p-4"
    >
        <span
            class="flex size-9 shrink-0 items-center justify-center rounded-full bg-accent text-action-text"
        >
            <MessageCircle
                class="size-[18px]"
                :stroke-width="1.75"
                aria-hidden="true"
            />
        </span>
        <div class="min-w-0 flex-1">
            <h3 class="text-base font-semibold">WhatsApp</h3>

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
        </div>
        <Button as-child variant="outline" size="sm">
            <Link :href="show()">Gerenciar conexão</Link>
        </Button>
    </section>
</template>
