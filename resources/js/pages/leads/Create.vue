<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { Check } from '@lucide/vue';
import CardFooterBar from '@/components/CardFooterBar.vue';
import FormCard from '@/components/FormCard.vue';
import LeadFormFields from '@/components/leads/LeadFormFields.vue';
import PageFrame from '@/components/PageFrame.vue';
import { Button } from '@/components/ui/button';
import { usePhoneMask } from '@/composables/usePhoneMask';
import { dashboard } from '@/routes';
import { index, store } from '@/routes/leads';

const { toSubmittedPhone } = usePhoneMask();

const breadcrumbs = [
    { title: 'Dashboard', href: dashboard() },
    { title: 'Leads', href: index() },
    { title: 'Novo lead', href: store() },
];

defineOptions({
    layout: { panels: true },
});
</script>

<template>
    <Head title="Novo lead" />

    <PageFrame :breadcrumbs="breadcrumbs" body-class="max-w-4xl">
        <FormCard
            title="Criar lead"
            description="Preencha os dados da empresa para adicioná-la ao pipeline."
            :close-href="index()"
        >
            <Form
                v-bind="store.form()"
                :transform="
                    (data) => ({
                        ...data,
                        phone: toSubmittedPhone(data.phone as string),
                    })
                "
                v-slot="{ errors, processing }"
            >
                <LeadFormFields :errors="errors" />

                <CardFooterBar>
                    <Button as-child variant="outline">
                        <Link :href="index()">Cancelar</Link>
                    </Button>
                    <Button type="submit" :disabled="processing">
                        <Check aria-hidden="true" />
                        Salvar lead
                    </Button>
                </CardFooterBar>
            </Form>
        </FormCard>
    </PageFrame>
</template>
