<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import LeadFormFields from '@/components/leads/LeadFormFields.vue';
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

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Conversas', href: index() },
            { title: 'Novo contato', href: '' },
        ],
    },
});
</script>

<template>
    <Head title="Novo contato" />

    <div class="mx-auto flex w-full max-w-xl flex-col gap-6 p-6">
        <Heading
            title="Novo contato"
            description="O contato será vinculado a esta conversa. O status inicial será Novo."
        />

        <Form
            v-bind="store.form(props.conversation.id)"
            :transform="
                (data) => ({
                    ...data,
                    phone: toSubmittedPhone(data.phone as string),
                })
            "
            class="space-y-6"
            v-slot="{ errors, processing }"
        >
            <LeadFormFields :lead="{ phone: props.phone }" :errors="errors" />

            <div class="flex items-center gap-3">
                <Button
                    type="submit"
                    :disabled="processing"
                    class="rounded-full"
                >
                    Salvar contato
                </Button>
                <Button as-child variant="secondary" class="rounded-full">
                    <Link :href="show(props.conversation.id)">Cancelar</Link>
                </Button>
            </div>
        </Form>
    </div>
</template>
