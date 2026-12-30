<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import CardFooterBar from '@/components/CardFooterBar.vue';
import FormCard from '@/components/FormCard.vue';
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

    <PageFrame :breadcrumbs="breadcrumbs" body-class="max-w-4xl">
        <FormCard
            title="Editar modelo de mensagem"
            :description="`Atualize o modelo ${props.messageTemplate.name}.`"
            :close-href="index()"
        >
            <Form
                v-bind="update.form(props.messageTemplate.id)"
                v-slot="{ errors, processing }"
            >
                <MessageTemplateFormFields
                    :message-template="props.messageTemplate"
                    :errors="errors"
                />

                <CardFooterBar>
                    <Button as-child variant="outline">
                        <Link :href="index()">Cancelar</Link>
                    </Button>
                    <Button type="submit" :disabled="processing">
                        Salvar alterações
                    </Button>
                </CardFooterBar>
            </Form>
        </FormCard>
    </PageFrame>
</template>
