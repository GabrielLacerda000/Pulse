<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { Check } from '@lucide/vue';
import { computed, ref } from 'vue';
import CardFooterBar from '@/components/CardFooterBar.vue';
import FormCard from '@/components/FormCard.vue';
import LeadFormFields from '@/components/leads/LeadFormFields.vue';
import PhoneChangeQuestion from '@/components/leads/PhoneChangeQuestion.vue';
import PageFrame from '@/components/PageFrame.vue';
import { Button } from '@/components/ui/button';
import { usePhoneMask } from '@/composables/usePhoneMask';
import { dashboard } from '@/routes';
import { index, show, update } from '@/routes/leads';
import type { Lead } from '@/types';

const props = defineProps<{
    lead: Lead;
}>();

const { toSubmittedPhone, formatPhoneDisplay } = usePhoneMask();

const digitsOf = (phone: string) => phone.replace(/\D/g, '');

const typedPhone = ref(formatPhoneDisplay(props.lead.phone));

// A Lead without a usable number has no old one to ask about.
const isPhoneChanged = computed(
    () =>
        props.lead.whatsapp_phone !== null &&
        digitsOf(typedPhone.value) !==
            digitsOf(formatPhoneDisplay(props.lead.phone)),
);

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

    <PageFrame :breadcrumbs="breadcrumbs" body-class="max-w-4xl">
        <FormCard
            title="Editar lead"
            :description="`Atualize os dados de ${lead.company_name}.`"
            :close-href="show(lead.id)"
        >
            <Form
                v-bind="update.form(lead.id)"
                :transform="
                    (data) => ({
                        ...data,
                        phone: toSubmittedPhone(data.phone as string),
                    })
                "
                v-slot="{ errors, processing }"
            >
                <LeadFormFields
                    :lead="lead"
                    :errors="errors"
                    @phone-input="typedPhone = $event"
                >
                    <template #after-phone>
                        <PhoneChangeQuestion
                            v-if="isPhoneChanged"
                            :error="errors.phone_correction"
                        />
                    </template>
                </LeadFormFields>

                <CardFooterBar>
                    <Button as-child variant="outline">
                        <Link :href="show(lead.id)">Cancelar</Link>
                    </Button>
                    <Button type="submit" :disabled="processing">
                        <Check aria-hidden="true" />
                        Salvar alterações
                    </Button>
                </CardFooterBar>
            </Form>
        </FormCard>
    </PageFrame>
</template>
