<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import CardFooterBar from '@/components/CardFooterBar.vue';
import FormCard from '@/components/FormCard.vue';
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

    <PageFrame :breadcrumbs="breadcrumbs" body-class="max-w-4xl">
        <FormCard
            title="Novo modelo de mensagem"
            description="Cadastre um modelo de WhatsApp reutilizável."
            :close-href="index()"
        >
            <Form v-bind="store.form()" v-slot="{ errors, processing }">
                <MessageTemplateFormFields :errors="errors" />

                <CardFooterBar>
                    <Button as-child variant="outline">
                        <Link :href="index()">Cancelar</Link>
                    </Button>
                    <Button type="submit" :disabled="processing">
                        Salvar modelo
                    </Button>
                </CardFooterBar>
            </Form>
        </FormCard>
    </PageFrame>
</template>
