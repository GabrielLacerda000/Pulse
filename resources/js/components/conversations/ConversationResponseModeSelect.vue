<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed } from 'vue';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    RESPONSE_MODE_LABELS,
    RESPONSE_MODE_ORDER,
} from '@/constants/responseMode';
import { update } from '@/routes/conversations/response-mode';
import type {
    ConversationDetail,
    ConversationResponseMode,
    ResponseMode,
} from '@/types';

const FOLLOW_DEFAULT = 'default';

const props = defineProps<{
    conversation: ConversationDetail;
    responseMode: ConversationResponseMode;
}>();

const selected = computed(() => props.responseMode.selected ?? FOLLOW_DEFAULT);

function changeMode(value: unknown) {
    router.put(
        update(props.conversation.id).url,
        {
            response_mode:
                value === FOLLOW_DEFAULT ? null : (value as ResponseMode),
        },
        { preserveScroll: true },
    );
}
</script>

<template>
    <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
        <Label for="response_mode" class="font-semibold">Quem responde</Label>
        <Select :model-value="selected" @update:model-value="changeMode">
            <SelectTrigger id="response_mode" size="sm">
                <SelectValue />
            </SelectTrigger>
            <SelectContent>
                <SelectItem :value="FOLLOW_DEFAULT">
                    Padrão:
                    {{ RESPONSE_MODE_LABELS[props.responseMode.default] }}
                </SelectItem>
                <SelectItem
                    v-for="mode in RESPONSE_MODE_ORDER"
                    :key="mode"
                    :value="mode"
                >
                    {{ RESPONSE_MODE_LABELS[mode] }}
                </SelectItem>
            </SelectContent>
        </Select>
        <p class="w-full text-[13px] leading-[18px] text-muted-foreground">
            {{
                props.conversation.lead === null
                    ? 'O agente não responde números que não são contatos.'
                    : 'Ao responder, por aqui ou pelo celular, a conversa passa para manual até você devolver.'
            }}
        </p>
    </div>
</template>
