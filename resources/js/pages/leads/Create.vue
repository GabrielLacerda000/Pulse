<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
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

    <PageFrame
        :breadcrumbs="breadcrumbs"
        title="Novo lead"
        description="Cadastre um lead manualmente. O status inicial será Novo."
        body-class="max-w-4xl"
    >
        <Form
            v-bind="store.form()"
            :transform="
                (data) => ({
                    ...data,
                    phone: toSubmittedPhone(data.phone as string),
                })
            "
            class="overflow-hidden rounded-lg border bg-card"
            v-slot="{ errors, processing }"
        >
            <LeadFormFields :errors="errors" />

            <div
                class="flex justify-end gap-2 bg-secondary px-4 py-3.5 md:px-6"
            >
                <Button as-child variant="outline">
                    <Link :href="index()">Cancelar</Link>
                </Button>
                <Button type="submit" :disabled="processing">
                    Salvar lead
                </Button>
            </div>
        </Form>
    </PageFrame>
</template>
