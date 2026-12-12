<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import LeadFormFields from '@/components/leads/LeadFormFields.vue';
import PageFrame from '@/components/PageFrame.vue';
import { Button } from '@/components/ui/button';
import { usePhoneMask } from '@/composables/usePhoneMask';
import { dashboard } from '@/routes';
import { index, show, update } from '@/routes/leads';
import type { Lead } from '@/types';

defineProps<{
    lead: Lead;
}>();

const { toSubmittedPhone } = usePhoneMask();

const breadcrumbs = [
    { title: 'Dashboard', href: dashboard() },
    { title: 'Leads', href: index() },
    { title: 'Editar lead', href: '' },
];

defineOptions({
    layout: { panels: true },
});
</script>

<template>
    <Head :title="`Editar ${lead.company_name}`" />

    <PageFrame
        :breadcrumbs="breadcrumbs"
        title="Editar lead"
        :description="`Atualize os dados de ${lead.company_name}`"
        body-class="max-w-4xl"
    >
        <Form
            v-bind="update.form(lead.id)"
            :transform="
                (data) => ({
                    ...data,
                    phone: toSubmittedPhone(data.phone as string),
                })
            "
            class="overflow-hidden rounded-lg border bg-card"
            v-slot="{ errors, processing }"
        >
            <LeadFormFields :lead="lead" :errors="errors" />

            <div
                class="flex justify-end gap-2 bg-secondary px-4 py-3.5 md:px-6"
            >
                <Button as-child variant="outline">
                    <Link :href="show(lead.id)">Cancelar</Link>
                </Button>
                <Button type="submit" :disabled="processing">
                    Salvar alterações
                </Button>
            </div>
        </Form>
    </PageFrame>
</template>
