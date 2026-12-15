<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Info, TriangleAlert } from '@lucide/vue';
import { computed, ref } from 'vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { destroy } from '@/routes/conversations/attention';
import { update } from '@/routes/conversations/response-mode';
import type { AttentionRequest, ResponseMode } from '@/types';

const props = defineProps<{
    conversationId: number;
    attentionRequest: AttentionRequest;
    hasLead: boolean;
    isOptedOut: boolean;
}>();

/** The Agent answers only a Lead that has not opted out. */
const canHandBack = computed(() => props.hasLead && !props.isOptedOut);

const isSending = ref(false);

const visitOptions = {
    preserveScroll: true,
    onStart: () => (isSending.value = true),
    onFinish: () => (isSending.value = false),
};

function markAsResolved() {
    router.delete(destroy(props.conversationId).url, visitOptions);
}

/** Changing the mode also resolves the request. */
function resolveAndHandBack(mode: Exclude<ResponseMode, 'manual'>) {
    router.put(
        update(props.conversationId).url,
        { response_mode: mode },
        visitOptions,
    );
}
</script>

<template>
    <Alert class="border-transparent bg-attention-soft px-5 py-4 text-text">
        <TriangleAlert class="text-attention" />
        <AlertTitle
            class="flex items-center gap-2 text-base font-semibold text-attention"
        >
            Precisa de você
            <Tooltip>
                <TooltipTrigger as-child>
                    <button
                        type="button"
                        class="inline-flex text-attention hover:text-text"
                        :aria-label="
                            canHandBack
                                ? 'Diferença entre as três formas de resolver'
                                : 'O que significa marcar como resolvida'
                        "
                    >
                        <Info class="size-4" />
                    </button>
                </TooltipTrigger>
                <TooltipContent class="max-w-xs">
                    <p>
                        Marcar como resolvida: o alerta some, a conversa sai da
                        lista “Precisam de você” e fica em modo manual. Nada é
                        enviado ao contato.
                    </p>
                    <template v-if="canHandBack">
                        <p class="mt-2">
                            Voltar ao automático: resolve e o agente passa a
                            responder sozinho.
                        </p>
                        <p class="mt-2">
                            Usar sugestão: resolve e o agente escreve a resposta
                            para você aprovar.
                        </p>
                        <p class="mt-2">
                            O agente não responde a mensagem que já estava
                            pendente, só a próxima do contato.
                        </p>
                    </template>
                </TooltipContent>
            </Tooltip>
        </AlertTitle>
        <AlertDescription class="text-text">
            <p class="text-sm leading-relaxed">{{ attentionRequest.reason }}</p>
            <div class="mt-4 flex flex-wrap gap-2">
                <Button size="sm" :disabled="isSending" @click="markAsResolved">
                    Marcar como resolvida
                </Button>
                <template v-if="canHandBack">
                    <Button
                        variant="outline"
                        size="sm"
                        :disabled="isSending"
                        @click="resolveAndHandBack('automatic')"
                    >
                        Resolver e voltar ao automático
                    </Button>
                    <Button
                        variant="outline"
                        size="sm"
                        :disabled="isSending"
                        @click="resolveAndHandBack('suggestion')"
                    >
                        Resolver e usar sugestão
                    </Button>
                </template>
            </div>
        </AlertDescription>
    </Alert>
</template>
