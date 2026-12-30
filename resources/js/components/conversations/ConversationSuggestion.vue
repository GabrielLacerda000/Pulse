<script setup lang="ts">
import { Form, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { destroy } from '@/routes/suggestions';
import { store } from '@/routes/suggestions/approval';
import type { Suggestion } from '@/types';

const props = defineProps<{
    suggestion: Suggestion;
}>();

/** The User approved the draft. Emitted on submit: success unmounts this. */
const emit = defineEmits<{
    send: [];
}>();

// Key this component by suggestion id: polling must not overwrite an edit.
const content = ref<string>(props.suggestion.content);

function discard() {
    router.delete(destroy(props.suggestion.id).url, { preserveScroll: true });
}
</script>

<template>
    <Form
        v-bind="store.form(props.suggestion.id)"
        :options="{ preserveScroll: true }"
        v-slot="{ errors, processing }"
        class="space-y-3 rounded-lg border border-input p-3.5"
        @start="emit('send')"
    >
        <Label for="suggestion_content">Resposta sugerida</Label>
        <Textarea
            id="suggestion_content"
            v-model="content"
            name="content"
            maxlength="4096"
            required
        />
        <InputError :message="errors.content" />
        <div class="flex flex-wrap items-center justify-between gap-2">
            <p class="text-sm text-muted-foreground">
                Nada é enviado ao lead sem a sua aprovação.
            </p>
            <div class="flex gap-2">
                <Button
                    type="button"
                    variant="outline"
                    :disabled="processing"
                    @click="discard"
                >
                    Descartar
                </Button>
                <Button type="submit" :disabled="processing">
                    {{ processing ? 'Enviando...' : 'Aprovar e enviar' }}
                </Button>
            </div>
        </div>
    </Form>
</template>
