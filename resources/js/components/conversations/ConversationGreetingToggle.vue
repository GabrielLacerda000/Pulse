<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import {
    destroy,
    update,
} from '@/routes/conversations/messages/automated-greeting';
import type { Message } from '@/types';

const props = defineProps<{
    conversationId: number;
    message: Message;
}>();

const emit = defineEmits<{
    toggled: [isAutomatedGreeting: boolean];
}>();

// Read before submitting: the response may update the message first.
const requestedIsAutomatedGreeting = ref(false);

const form = computed(() => {
    const action = props.message.is_automated_greeting ? destroy : update;

    return action.form({
        conversation: props.conversationId,
        message: props.message.id,
    });
});
</script>

<template>
    <Form
        v-bind="form"
        :options="{ preserveScroll: true }"
        @start="
            requestedIsAutomatedGreeting = !props.message.is_automated_greeting
        "
        @success="emit('toggled', requestedIsAutomatedGreeting)"
        class="mt-1 flex flex-wrap items-center gap-x-2 text-xs text-muted-foreground"
        v-slot="{ processing }"
    >
        <span v-if="props.message.is_automated_greeting">
            Saudação automática, não conta como resposta.
        </span>
        <Button
            type="submit"
            variant="link"
            class="h-auto p-0 text-xs text-muted-foreground underline"
            :disabled="processing"
        >
            {{
                props.message.is_automated_greeting
                    ? 'É uma resposta'
                    : 'Marcar como saudação automática'
            }}
        </Button>
    </Form>
</template>
