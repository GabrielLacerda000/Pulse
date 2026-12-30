<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { SendHorizontal } from '@lucide/vue';
import { ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { store } from '@/routes/conversations/messages';

const props = defineProps<{
    conversationId: number;
}>();

const content = ref<string>('');

// Not crypto.randomUUID(), which plain HTTP does not have.
function newSubmissionId(): string {
    return `${Date.now().toString(36)}-${Math.random().toString(36).slice(2)}`;
}

// Stays the same until the text changes, so the server can tell a repeat.
const submissionId = ref<string>(newSubmissionId());

watch(content, () => {
    submissionId.value = newSubmissionId();
});

function clearContent() {
    content.value = '';
}

/**
 * Enter sends, as in WhatsApp; Ctrl+Enter (or Shift+Enter) breaks the line.
 */
function handleEnter(event: KeyboardEvent, isSending: boolean) {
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

    if (!event.repeat && !isSending && content.value.trim() !== '') {
        field.form?.requestSubmit();
    }
}
</script>

<template>
    <Form
        v-bind="store.form(props.conversationId)"
        :options="{ preserveScroll: true }"
        :transform="(data) => ({ ...data, submission_id: submissionId })"
        v-slot="{ errors, processing }"
        class="space-y-1"
        @success="clearContent"
    >
        <div class="flex items-end gap-2">
            <Textarea
                v-model="content"
                name="content"
                aria-label="Mensagem"
                placeholder="Escreva sua mensagem"
                maxlength="4096"
                rows="1"
                class="max-h-40 min-h-10 resize-none border-0 px-0 py-2 focus-visible:ring-0"
                required
                @keydown.enter="handleEnter($event, processing)"
            />
            <Button
                type="submit"
                class="shrink-0"
                aria-label="Enviar mensagem"
                :disabled="processing || content.trim() === ''"
            >
                <SendHorizontal />
                Enviar
            </Button>
        </div>
        <InputError :message="errors.content" />
    </Form>
</template>
