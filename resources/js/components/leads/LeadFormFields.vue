<script setup lang="ts">
import {
    AtSign,
    Building2,
    Globe,
    Mail,
    MapPin,
    Phone,
    Tag,
} from '@lucide/vue';
import { vMaska } from 'maska/vue';
import FormField from '@/components/FormField.vue';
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

const emit = defineEmits<{
    phoneInput: [value: string];
}>();
</script>

<template>
    <div class="flex flex-col gap-4 px-6 py-5">
        <FormField
            v-slot="{ id, invalid, describedBy }"
            label="Nome da empresa"
            for="company_name"
            :icon="Building2"
            :error="errors.company_name"
        >
            <Input
                :id="id"
                name="company_name"
                :default-value="lead.company_name ?? ''"
                required
                placeholder="Ex.: Ferreira Odontologia"
                :aria-invalid="invalid"
                :aria-describedby="describedBy"
            />
        </FormField>
        <div class="grid gap-x-3 gap-y-4 sm:grid-cols-2">
            <FormField
                v-slot="{ id, invalid, describedBy }"
                label="Categoria"
                for="category"
                :icon="Tag"
                :error="errors.category"
            >
                <Input
                    :id="id"
                    name="category"
                    :default-value="lead.category ?? ''"
                    placeholder="Ex.: Clínica odontológica"
                    :aria-invalid="invalid"
                    :aria-describedby="describedBy"
                />
            </FormField>
            <FormField
                v-slot="{ id, invalid, describedBy }"
                label="Telefone"
                for="phone"
                :icon="Phone"
                :error="errors.phone"
            >
                <Input
                    :id="id"
                    name="phone"
                    v-maska="isForeignPhone(lead.phone) ? {} : phoneMaskOptions"
                    :default-value="formatPhoneDisplay(lead.phone)"
                    placeholder="(00) 00000-0000"
                    :aria-invalid="invalid"
                    :aria-describedby="describedBy"
                    @input="
                        emit(
                            'phoneInput',
                            ($event.target as HTMLInputElement).value,
                        )
                    "
                />
            </FormField>
        </div>
        <slot name="after-phone" />
        <div class="grid gap-x-3 gap-y-4 sm:grid-cols-2">
            <FormField
                v-slot="{ id, invalid, describedBy }"
                label="E-mail"
                for="email"
                :icon="Mail"
                :error="errors.email"
            >
                <Input
                    :id="id"
                    name="email"
                    type="email"
                    :default-value="lead.email ?? ''"
                    placeholder="contato@empresa.com.br"
                    :aria-invalid="invalid"
                    :aria-describedby="describedBy"
                />
            </FormField>
            <FormField
                v-slot="{ id, invalid, describedBy }"
                label="Site"
                for="website"
                :icon="Globe"
                :error="errors.website"
            >
                <Input
                    :id="id"
                    name="website"
                    :default-value="lead.website ?? ''"
                    placeholder="www.empresa.com.br"
                    :aria-invalid="invalid"
                    :aria-describedby="describedBy"
                />
            </FormField>
        </div>
        <FormField
            v-slot="{ id, invalid, describedBy }"
            label="Instagram"
            for="instagram"
            :icon="AtSign"
            :error="errors.instagram"
        >
            <Input
                :id="id"
                name="instagram"
                :default-value="lead.instagram ?? ''"
                placeholder="@empresa"
                :aria-invalid="invalid"
                :aria-describedby="describedBy"
            />
        </FormField>
        <div class="grid gap-x-3 gap-y-4 sm:grid-cols-[1fr_140px]">
            <FormField
                v-slot="{ id, invalid, describedBy }"
                label="Cidade"
                for="city"
                :icon="MapPin"
                :error="errors.city"
            >
                <Input
                    :id="id"
                    name="city"
                    :default-value="lead.city ?? ''"
                    placeholder="Ex.: Belo Horizonte"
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
                    placeholder="UF"
                    :aria-invalid="invalid"
                    :aria-describedby="describedBy"
                />
            </FormField>
        </div>
        <FormField
            v-slot="{ id, invalid, describedBy }"
            label="Notas de observação"
            for="notes"
            :error="errors.notes"
        >
            <Textarea
                :id="id"
                name="notes"
                :default-value="lead.notes ?? ''"
                placeholder="Anote contexto, interesses ou próximos passos..."
                class="min-h-24"
                :aria-invalid="invalid"
                :aria-describedby="describedBy"
            />
        </FormField>
    </div>
</template>
