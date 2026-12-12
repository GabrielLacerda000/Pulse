<script setup lang="ts">
import { computed, ref } from 'vue';
import FormField from '@/components/FormField.vue';
import FormSection from '@/components/FormSection.vue';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import type { MessageTemplate } from '@/types';

const SAMPLE_VARIABLES: Record<string, string> = {
    nome: 'Boutique Maré',
    cidade: 'Maceió',
};

type Errors = Partial<Record<'name' | 'content', string>>;

const props = withDefaults(
    defineProps<{
        messageTemplate?: Partial<MessageTemplate>;
        errors?: Errors;
    }>(),
    {
        messageTemplate: () => ({}),
        errors: () => ({}),
    },
);

const content = ref(props.messageTemplate.content ?? '');

const preview = computed(() =>
    content.value.replace(
        /\{(\w+)\}/g,
        (match, variable: string) => SAMPLE_VARIABLES[variable] ?? '',
    ),
);
</script>

<template>
    <div class="[&>section:last-child]:border-b">
        <FormSection
            title="Modelo"
            description="O nome é só para você; o lead não o vê."
        >
            <FormField
                v-slot="{ id, invalid, describedBy }"
                label="Nome do modelo"
                for="name"
                :error="errors.name"
            >
                <Input
                    :id="id"
                    name="name"
                    :default-value="messageTemplate.name ?? ''"
                    required
                    placeholder="Primeiro contato"
                    :aria-invalid="invalid"
                    :aria-describedby="describedBy"
                />
            </FormField>

            <FormField
                v-slot="{ id, invalid, describedBy }"
                label="Mensagem"
                for="content"
                :error="errors.content"
            >
                <Textarea
                    :id="id"
                    name="content"
                    v-model="content"
                    required
                    placeholder="Olá {nome}, tudo bem? Vi que sua empresa em {cidade}..."
                    class="min-h-32"
                    :aria-invalid="invalid"
                    :aria-describedby="describedBy"
                />
                <p class="text-[13px] font-medium text-muted-foreground">
                    Use <code>{nome}</code> e <code>{cidade}</code> para inserir
                    os dados do lead automaticamente.
                </p>
            </FormField>
        </FormSection>

        <FormSection
            title="Prévia"
            description="Com dados fictícios: Boutique Maré, Maceió."
        >
            <div
                class="min-h-16 max-w-md rounded-lg rounded-tl-none border bg-secondary px-3 py-2 text-sm whitespace-pre-wrap text-foreground"
                aria-live="polite"
            >
                {{ preview || 'A prévia da mensagem aparece aqui.' }}
            </div>
        </FormSection>
    </div>
</template>
