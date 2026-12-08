<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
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
</script>

<template>
    <Form
        v-bind="store.form(props.conversationId)"
        :options="{ preserveScroll: true }"
        v-slot="{ errors, processing }"
        class="space-y-2"
        @success="clearContent"
    >
        <div class="flex items-end gap-3">
            <Textarea
                v-model="content"
                name="content"
                aria-label="Mensagem"
                placeholder="Escreva sua resposta..."
                maxlength="4096"
                required
            />
            <Button type="submit" :disabled="processing">
                {{ processing ? 'Enviando...' : 'Enviar' }}
            </Button>
        </div>
        <InputError :message="errors.content" />
    </Form>
</template>
