<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { SendHorizontal } from '@lucide/vue';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { store } from '@/routes/conversations/messages';

const props = defineProps<{
    conversationId: number;
}>();

const content = ref<string>('');

function clearContent() {
    content.value = '';
}

/**
 * Enter sends, as in WhatsApp; Ctrl+Enter (or Shift+Enter) breaks the line.
 */
function handleEnter(event: KeyboardEvent) {
    if (event.isComposing) {
        return;
    }

    const field = event.target as HTMLTextAreaElement;

    if (event.ctrlKey || event.metaKey) {
        event.preventDefault();
        field.setRangeText(
            '\n',
            field.selectionStart,
            field.selectionEnd,
            'end',
        );
        content.value = field.value;

        return;
    }

    if (event.shiftKey) {
        return;
    }

    event.preventDefault();

    if (content.value.trim() !== '') {
        field.form?.requestSubmit();
    }
}
</script>

<template>
    <Form
        v-bind="store.form(props.conversationId)"
        :options="{ preserveScroll: true }"
        v-slot="{ errors, processing }"
        class="space-y-1"
        @success="clearContent"
    >
        <div class="flex items-end gap-2">
            <Textarea
                v-model="content"
                name="content"
                aria-label="Mensagem"
                placeholder="Digite uma mensagem"
                maxlength="4096"
                rows="1"
                class="max-h-40 min-h-10 resize-none rounded-2xl py-2.5"
                required
                @keydown.enter="handleEnter"
            />
            <Button
                type="submit"
                size="icon"
                class="size-10 shrink-0 rounded-full"
                aria-label="Enviar mensagem"
                :disabled="processing || content.trim() === ''"
            >
                <SendHorizontal />
            </Button>
        </div>
        <InputError :message="errors.content" />
    </Form>
</template>
