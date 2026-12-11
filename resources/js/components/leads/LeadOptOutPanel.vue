<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { Ban } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { destroy, store } from '@/routes/leads/opt-out';

withDefaults(
    defineProps<{
        leadId: number;
        isOptedOut: boolean;
        /** `footer` closes a narrow column; `card` stands on its own. */
        variant?: 'card' | 'footer';
    }>(),
    { variant: 'card' },
);
</script>

<template>
    <Form
        v-if="variant === 'footer'"
        v-bind="isOptedOut ? destroy.form(leadId) : store.form(leadId)"
        :options="{ preserveScroll: true }"
        v-slot="{ processing }"
        class="mt-auto flex flex-col gap-1.5 border-t border-border pt-3.5"
    >
        <Button
            type="submit"
            variant="outline"
            :class="{ 'text-destructive hover:text-destructive': !isOptedOut }"
            :disabled="processing"
        >
            <Ban />
            {{
                isOptedOut
                    ? 'Voltar a enviar mensagens'
                    : 'Parar de enviar mensagens'
            }}
        </Button>
        <p class="text-[13px] leading-[18px] text-muted-foreground">
            {{
                isOptedOut
                    ? 'Este contato está fora das campanhas e follow-ups.'
                    : 'O contato sai das campanhas e follow-ups e vai para Perdido.'
            }}
        </p>
    </Form>

    <div v-else class="space-y-3 rounded-xl border border-border p-4">
        <h3 class="text-sm font-semibold text-muted-foreground uppercase">
            Opt-out
        </h3>

        <p class="text-sm text-foreground">
            {{
                isOptedOut
                    ? 'Este número pediu para não receber mensagens: campanhas e follow-ups o ignoram.'
                    : 'Marque se o contato pediu para não receber mais mensagens. Ele será movido para perdido.'
            }}
        </p>

        <Form
            v-bind="isOptedOut ? destroy.form(leadId) : store.form(leadId)"
            :options="{ preserveScroll: true }"
            v-slot="{ processing }"
        >
            <Button
                type="submit"
                variant="outline"
                class="rounded-full"
                :disabled="processing"
            >
                {{ isOptedOut ? 'Desfazer opt-out' : 'Marcar opt-out' }}
            </Button>
        </Form>
    </div>
</template>
