<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import MessageTemplateFormFields from '@/components/message-templates/MessageTemplateFormFields.vue';
import PageFrame from '@/components/PageFrame.vue';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import { index, update } from '@/routes/message-templates';
import type { MessageTemplate } from '@/types';

const props = defineProps<{
    messageTemplate: MessageTemplate;
}>();

const breadcrumbs = [
    { title: 'Dashboard', href: dashboard() },
    { title: 'Modelos de mensagem', href: index() },
    { title: 'Editar modelo', href: '' },
];

defineOptions({
    layout: { panels: true },
});
</script>

<template>
    <Head :title="`Editar ${props.messageTemplate.name}`" />

    <PageFrame
        :breadcrumbs="breadcrumbs"
        title="Editar modelo de mensagem"
        :description="`Atualize o modelo ${props.messageTemplate.name}`"
        body-class="max-w-4xl"
    >
        <Form
            v-bind="update.form(props.messageTemplate.id)"
            class="overflow-hidden rounded-lg border bg-card"
            v-slot="{ errors, processing }"
        >
            <MessageTemplateFormFields
                :message-template="props.messageTemplate"
                :errors="errors"
            />

            <div
                class="flex justify-end gap-2 bg-secondary px-4 py-3.5 md:px-6"
            >
                <Button as-child variant="outline">
                    <Link :href="index()">Cancelar</Link>
                </Button>
                <Button type="submit" :disabled="processing">
                    Salvar alterações
                </Button>
            </div>
        </Form>
    </PageFrame>
</template>
