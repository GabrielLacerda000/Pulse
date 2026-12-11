<script setup lang="ts">
import { vMaska } from 'maska/vue';
import FormField from '@/components/FormField.vue';
import FormSection from '@/components/FormSection.vue';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { usePhoneMask } from '@/composables/usePhoneMask';
import type { Lead } from '@/types';

const { phoneMaskOptions, isForeignPhone, formatPhoneDisplay } = usePhoneMask();

type Errors = Partial<
    Record<
        | 'company_name'
        | 'category'
        | 'phone'
        | 'email'
        | 'website'
        | 'instagram'
        | 'city'
        | 'state'
        | 'notes',
        string
    >
>;

withDefaults(
    defineProps<{
        lead?: Partial<Lead>;
        errors?: Errors;
    }>(),
    {
        lead: () => ({}),
        errors: () => ({}),
    },
);
</script>

<template>
    <div class="[&>section:last-child]:border-b">
        <FormSection
            title="Empresa"
            description="Como o lead aparece na sua lista."
        >
            <FormField
                v-slot="{ id, invalid, describedBy }"
                label="Nome da empresa"
                for="company_name"
                :error="errors.company_name"
            >
                <Input
                    :id="id"
                    name="company_name"
                    :default-value="lead.company_name ?? ''"
                    required
                    placeholder="Clínica Exemplo"
                    :aria-invalid="invalid"
                    :aria-describedby="describedBy"
                />
            </FormField>
            <FormField
                v-slot="{ id, invalid, describedBy }"
                label="Categoria"
                for="category"
                :error="errors.category"
            >
                <Input
                    :id="id"
                    name="category"
                    :default-value="lead.category ?? ''"
                    placeholder="Clínica odontológica"
                    :aria-invalid="invalid"
                    :aria-describedby="describedBy"
                />
            </FormField>
        </FormSection>

        <FormSection title="Contato" description="Por onde falar com a pessoa.">
            <div class="grid gap-4 sm:grid-cols-2">
                <FormField
                    v-slot="{ id, invalid, describedBy }"
                    label="Telefone"
                    for="phone"
                    :error="errors.phone"
                >
                    <Input
                        :id="id"
                        name="phone"
                        v-maska="
                            isForeignPhone(lead.phone) ? {} : phoneMaskOptions
                        "
                        :default-value="formatPhoneDisplay(lead.phone)"
                        placeholder="(81) 99999-9999"
                        :aria-invalid="invalid"
                        :aria-describedby="describedBy"
                    />
                </FormField>
                <FormField
                    v-slot="{ id, invalid, describedBy }"
                    label="E-mail"
                    for="email"
                    :error="errors.email"
                >
                    <Input
                        :id="id"
                        name="email"
                        type="email"
                        :default-value="lead.email ?? ''"
                        placeholder="contato@exemplo.com.br"
                        :aria-invalid="invalid"
                        :aria-describedby="describedBy"
                    />
                </FormField>
            </div>
        </FormSection>

        <FormSection title="Presença digital" description="Opcional.">
            <div class="grid gap-4 sm:grid-cols-2">
                <FormField
                    v-slot="{ id, invalid, describedBy }"
                    label="Site"
                    for="website"
                    :error="errors.website"
                >
                    <Input
                        :id="id"
                        name="website"
                        :default-value="lead.website ?? ''"
                        placeholder="exemplo.com.br"
                        :aria-invalid="invalid"
                        :aria-describedby="describedBy"
                    />
                </FormField>
                <FormField
                    v-slot="{ id, invalid, describedBy }"
                    label="Instagram"
                    for="instagram"
                    :error="errors.instagram"
                >
                    <Input
                        :id="id"
                        name="instagram"
                        :default-value="lead.instagram ?? ''"
                        placeholder="@clinicaexemplo"
                        :aria-invalid="invalid"
                        :aria-describedby="describedBy"
                    />
                </FormField>
            </div>
        </FormSection>

        <FormSection
            title="Localização"
            description="Usada em {cidade} nas mensagens."
        >
            <div class="grid gap-4 sm:grid-cols-2">
                <FormField
                    v-slot="{ id, invalid, describedBy }"
                    label="Cidade"
                    for="city"
                    :error="errors.city"
                >
                    <Input
                        :id="id"
                        name="city"
                        :default-value="lead.city ?? ''"
                        placeholder="Recife"
                        :aria-invalid="invalid"
                        :aria-describedby="describedBy"
                    />
                </FormField>
                <FormField
                    v-slot="{ id, invalid, describedBy }"
                    label="Estado"
                    for="state"
                    :error="errors.state"
                >
                    <Input
                        :id="id"
                        name="state"
                        :default-value="lead.state ?? ''"
                        placeholder="PE"
                        :aria-invalid="invalid"
                        :aria-describedby="describedBy"
                    />
                </FormField>
            </div>
        </FormSection>

        <FormSection title="Notas" description="Só você e sua equipe veem.">
            <FormField
                v-slot="{ id, invalid, describedBy }"
                label="Notas"
                for="notes"
                :error="errors.notes"
            >
                <Textarea
                    :id="id"
                    name="notes"
                    :default-value="lead.notes ?? ''"
                    placeholder="Observações sobre o prospect..."
                    :aria-invalid="invalid"
                    :aria-describedby="describedBy"
                />
            </FormField>
        </FormSection>
    </div>
</template>
