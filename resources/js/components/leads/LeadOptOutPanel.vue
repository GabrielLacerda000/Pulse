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

    <section v-else class="flex flex-col gap-3 rounded-lg border bg-card p-5">
        <h3 class="text-lg leading-6 font-[650] tracking-tight">Mensagens</h3>

        <p class="text-sm text-muted-foreground">
            {{
                isOptedOut
                    ? 'Este número pediu para não receber mensagens: campanhas e follow-ups o ignoram.'
                    : 'Use se o contato pediu para não receber mais nada. Ele vai para Perdido.'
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
                :class="{
                    'text-destructive hover:text-destructive': !isOptedOut,
                }"
                :disabled="processing"
            >
                <Ban />
                {{
                    isOptedOut
                        ? 'Desfazer opt-out'
                        : 'Parar de enviar mensagens'
                }}
            </Button>
        </Form>
    </section>
</template>
