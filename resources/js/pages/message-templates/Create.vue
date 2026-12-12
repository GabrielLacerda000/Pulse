<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import MessageTemplateFormFields from '@/components/message-templates/MessageTemplateFormFields.vue';
import PageFrame from '@/components/PageFrame.vue';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import { index, store } from '@/routes/message-templates';

const breadcrumbs = [
    { title: 'Dashboard', href: dashboard() },
    { title: 'Modelos de mensagem', href: index() },
    { title: 'Novo modelo', href: store() },
];

defineOptions({
    layout: { panels: true },
});
</script>

<template>
    <Head title="Novo modelo de mensagem" />

    <PageFrame
        :breadcrumbs="breadcrumbs"
        title="Novo modelo de mensagem"
        description="Cadastre um modelo de mensagem de WhatsApp reutilizável."
        body-class="max-w-4xl"
    >
        <Form
            v-bind="store.form()"
            class="overflow-hidden rounded-lg border bg-card"
            v-slot="{ errors, processing }"
        >
            <MessageTemplateFormFields :errors="errors" />

            <div
                class="flex justify-end gap-2 bg-secondary px-4 py-3.5 md:px-6"
            >
                <Button as-child variant="outline">
                    <Link :href="index()">Cancelar</Link>
                </Button>
                <Button type="submit" :disabled="processing">
                    Salvar modelo
                </Button>
            </div>
        </Form>
    </PageFrame>
</template>
