<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import CardFooterBar from '@/components/CardFooterBar.vue';
import LeadFormFields from '@/components/leads/LeadFormFields.vue';
import PageFrame from '@/components/PageFrame.vue';
import { Button } from '@/components/ui/button';
import { usePhoneMask } from '@/composables/usePhoneMask';
import { dashboard } from '@/routes';
import { index, show } from '@/routes/conversations';
import { store } from '@/routes/conversations/lead';
import type { Conversation } from '@/types';

const props = defineProps<{
    conversation: Pick<Conversation, 'id'>;
    phone: string;
}>();

const { toSubmittedPhone } = usePhoneMask();

const breadcrumbs = [
    { title: 'Dashboard', href: dashboard() },
    { title: 'Conversas', href: index() },
    { title: 'Novo contato', href: '' },
];

defineOptions({
    layout: { panels: true },
});
</script>

<template>
    <Head title="Novo contato" />

    <PageFrame
        :breadcrumbs="breadcrumbs"
        title="Novo contato"
        description="O contato será vinculado a esta conversa. O status inicial será Novo."
        body-class="max-w-4xl"
    >
        <Form
            v-bind="store.form(props.conversation.id)"
            :transform="
                (data) => ({
                    ...data,
                    phone: toSubmittedPhone(data.phone as string),
                })
            "
            class="overflow-hidden rounded-lg border bg-card"
            v-slot="{ errors, processing }"
        >
            <LeadFormFields :lead="{ phone: props.phone }" :errors="errors" />

            <CardFooterBar>
                <Button as-child variant="outline">
                    <Link :href="show(props.conversation.id)">Cancelar</Link>
                </Button>
                <Button type="submit" :disabled="processing">
                    Salvar contato
                </Button>
            </CardFooterBar>
        </Form>
    </PageFrame>
</template>
