<script setup lang="ts">
import { Plus, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import IconButton from '@/components/IconButton.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import type { MessageTemplate } from '@/types';

const props = defineProps<{
    messageTemplates: MessageTemplate[];
    error?: string;
}>();

const messages = defineModel<string[]>({ default: () => [''] });

const templateToCopy = ref<string>('');
/** The message the preview shows: the last one the user touched. */
const activeIndex = ref(0);

const PREVIEW_VALUES: Record<string, string> = {
    '{nome}': 'Boutique Maré',
    '{cidade}': 'Maceió',
};

const previewParts = computed(() =>
    (messages.value[activeIndex.value] ?? messages.value[0] ?? '')
        .split(/(\{nome\}|\{cidade\})/)
        .map((part) => ({
            text: PREVIEW_VALUES[part] ?? part,
            isVariable: part in PREVIEW_VALUES,
        })),
);

const hasPreview = computed(() =>
    previewParts.value.some((part) => part.text.trim() !== ''),
);

const previewTime = new Intl.DateTimeFormat('pt-BR', {
    timeStyle: 'short',
}).format(new Date());

function addMessage() {
    messages.value = [...messages.value, ''];
    activeIndex.value = messages.value.length - 1;
}

function removeMessage(index: number) {
    messages.value = messages.value.filter((_, i) => i !== index);
    activeIndex.value = 0;
}

/** Fills the empty message being edited, or adds the template as a new one. */
function copyTemplate(templateId: string) {
    const template = props.messageTemplates.find(
        (candidate) => String(candidate.id) === templateId,
    );

    if (!template) {
        return;
    }

    if ((messages.value[activeIndex.value] ?? '').trim() === '') {
        messages.value = messages.value.map((message, index) =>
            index === activeIndex.value ? template.content : message,
        );
    } else {
        messages.value = [...messages.value, template.content];
        activeIndex.value = messages.value.length - 1;
    }

    templateToCopy.value = '';
}
</script>

<template>
    <div class="grid gap-3.5">
        <div v-if="messageTemplates.length > 0" class="grid gap-2">
            <Label for="message-template">Modelo</Label>
            <Select
                :model-value="templateToCopy"
                @update:model-value="(value) => copyTemplate(String(value))"
            >
                <SelectTrigger id="message-template" class="w-full">
                    <SelectValue placeholder="Escolha um modelo" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem
                        v-for="template in messageTemplates"
                        :key="template.id"
                        :value="String(template.id)"
                    >
                        {{ template.name }}
                    </SelectItem>
                </SelectContent>
            </Select>
            <p class="text-[13px] font-medium text-muted-foreground">
                Editar o texto aqui não altera o modelo original.
            </p>
        </div>

        <div
            v-for="(message, index) in messages"
            :key="index"
            class="flex items-start gap-2"
        >
            <Textarea
                v-model="messages[index]"
                name="messages[]"
                required
                placeholder="Olá {nome}, tudo bem?"
                :aria-label="`Mensagem ${index + 1}`"
                class="min-h-24"
                @focus="activeIndex = index"
            />
            <IconButton
                v-if="messages.length > 1"
                type="button"
                label="Remover mensagem"
                @click="removeMessage(index)"
            >
                <Trash2 class="size-5" />
            </IconButton>
        </div>

        <div>
            <Button
                type="button"
                variant="outline"
                size="sm"
                @click="addMessage"
            >
                <Plus class="size-4" />
                Nova mensagem
            </Button>
        </div>

        <div class="rounded-lg border bg-secondary p-5">
            <p
                v-if="hasPreview"
                class="ml-auto w-fit max-w-full rounded-lg bg-foreground px-3 py-2 text-[15px] leading-[22px] break-words whitespace-pre-wrap text-background"
            >
                <template v-for="(part, index) in previewParts" :key="index">
                    <strong v-if="part.isVariable">{{ part.text }}</strong>
                    <template v-else>{{ part.text }}</template>
                </template>
                <span class="block text-right text-xs opacity-70">{{
                    previewTime
                }}</span>
            </p>
            <p v-else class="text-center text-sm text-muted-foreground">
                A prévia da mensagem aparece aqui.
            </p>
        </div>

        <InputError :message="error" />
    </div>
</template>
