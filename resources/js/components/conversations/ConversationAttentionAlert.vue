<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { Info, TriangleAlert } from '@lucide/vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { destroy } from '@/routes/conversations/attention';
import type { AttentionRequest } from '@/types';

defineProps<{
    conversationId: number;
    attentionRequest: AttentionRequest;
}>();
</script>

<template>
    <Alert class="border-primary/60 bg-primary/10 px-5 py-4">
        <TriangleAlert class="text-amber-600 dark:text-primary" />
        <AlertTitle
            class="flex items-center gap-2 text-base font-semibold text-foreground"
        >
            Precisa de você
            <Tooltip>
                <TooltipTrigger as-child>
                    <button
                        type="button"
                        class="inline-flex text-muted-foreground hover:text-foreground"
                        aria-label="O que significa marcar como resolvida"
                    >
                        <Info class="size-4" />
                    </button>
                </TooltipTrigger>
                <TooltipContent class="max-w-xs">
                    Marcar como resolvida avisa o Pulse que você já cuidou desta
                    conversa: o alerta some e ela sai da lista “Precisam de
                    você”. Nada é enviado ao contato. O agente continua pausado,
                    e a conversa fica em modo manual até você escolher outra
                    opção em “Quem responde”.
                </TooltipContent>
            </Tooltip>
        </AlertTitle>
        <AlertDescription class="text-foreground">
            <p class="text-sm leading-relaxed">{{ attentionRequest.reason }}</p>
            <Form
                v-bind="destroy.form(conversationId)"
                :options="{ preserveScroll: true }"
                v-slot="{ processing }"
                class="mt-4"
            >
                <Button type="submit" size="sm" :disabled="processing">
                    Marcar como resolvida
                </Button>
            </Form>
        </AlertDescription>
    </Alert>
</template>
