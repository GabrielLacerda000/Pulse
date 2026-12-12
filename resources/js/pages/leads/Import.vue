<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import FileDropArea from '@/components/FileDropArea.vue';
import FormField from '@/components/FormField.vue';
import LeadImportSummary from '@/components/leads/LeadImportSummary.vue';
import PageFrame from '@/components/PageFrame.vue';
import StepIndicator from '@/components/StepIndicator.vue';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import { index } from '@/routes/leads';
import { create, preview as previewRoute, store } from '@/routes/leads/import';
import type { LeadImportPreview } from '@/types';

const props = defineProps<{
    preview?: LeadImportPreview | null;
}>();

const importableCount = computed(
    () => (props.preview?.total ?? 0) - (props.preview?.invalid ?? 0),
);

const hasFile = ref(false);

// The upload form is recreated empty when the preview is left behind.
watch(
    () => props.preview,
    () => (hasFile.value = false),
);

/** The current export layout, in the order ParseLeadImportAction requires. */
const expectedColumns = [
    'Nome',
    'Nicho',
    'Telefone',
    'WhatsApp provável',
    'Site',
    'Tem site',
    'Instagram',
    'E-mail',
    'Facebook',
    'Responsável',
    'Resumo',
    'Cidade',
    'Estado',
    'Score',
    'Avaliação',
    'Nº avaliações',
    'Fonte',
    'Google Maps',
    'Encontrado em',
];

const breadcrumbs = [
    { title: 'Dashboard', href: dashboard() },
    { title: 'Leads', href: index() },
    { title: 'Importar leads', href: create() },
];

defineOptions({
    layout: { panels: true },
});
</script>

<template>
    <Head title="Importar leads" />

    <PageFrame
        :breadcrumbs="breadcrumbs"
        title="Importar leads"
        description="Traga uma lista de contatos da planilha exportada pelo sistema de captação."
        body-class="max-w-4xl"
    >
        <StepIndicator
            :steps="['Escolher arquivo', 'Conferir e importar']"
            :current="props.preview ? 1 : 0"
        />

        <Form
            v-if="!props.preview"
            v-bind="previewRoute.form()"
            class="overflow-hidden rounded-lg border bg-card"
            v-slot="{ errors, processing }"
        >
            <div class="flex flex-col gap-4 px-4 py-5 md:px-6">
                <FormField
                    v-slot="{ id, invalid, describedBy }"
                    label="Planilha"
                    for="file"
                    :error="errors.file"
                >
                    <FileDropArea
                        :id="id"
                        name="file"
                        accept=".xlsx,.csv,.txt"
                        hint="Arquivo .xlsx, .csv ou .txt, até 10 MB."
                        :invalid="invalid"
                        :described-by="describedBy"
                        @select="(file) => (hasFile = file !== null)"
                    />
                </FormField>

                <div class="text-sm text-muted-foreground">
                    <p>
                        A primeira linha deve ter os nomes das colunas,
                        exatamente como no arquivo exportado. Só o
                        <strong class="text-foreground">Nome</strong> precisa
                        estar preenchido em cada linha.
                    </p>
                    <details class="mt-2">
                        <summary
                            class="cursor-pointer font-semibold text-action-text dark:text-primary"
                        >
                            Ver as colunas esperadas
                        </summary>
                        <p class="mt-2">
                            Nesta ordem: {{ expectedColumns.join(', ') }}.
                        </p>
                        <p class="mt-1">
                            Planilhas no formato antigo da exportação (com
                            Categoria e Criado em) também são aceitas.
                        </p>
                    </details>
                </div>
            </div>

            <div
                class="flex flex-wrap justify-between gap-2 border-t bg-secondary px-4 py-3.5 md:px-6"
            >
                <Button as-child variant="ghost">
                    <Link :href="index()">Cancelar</Link>
                </Button>
                <Button type="submit" :disabled="processing || !hasFile">
                    Continuar
                </Button>
            </div>
        </Form>

        <div v-else class="overflow-hidden rounded-lg border bg-card">
            <LeadImportSummary :preview="props.preview" />

            <div
                class="flex flex-wrap items-center justify-between gap-2 border-t bg-secondary px-4 py-3.5 md:px-6"
            >
                <Button as-child variant="ghost">
                    <Link :href="index()">Cancelar</Link>
                </Button>
                <div class="flex flex-wrap gap-2">
                    <Button as-child variant="outline">
                        <Link :href="create()">Escolher outro arquivo</Link>
                    </Button>
                    <Form v-bind="store.form()" v-slot="{ processing }">
                        <Button
                            type="submit"
                            :disabled="processing || importableCount === 0"
                        >
                            Importar {{ importableCount }}
                            {{ importableCount === 1 ? 'lead' : 'leads' }}
                        </Button>
                    </Form>
                </div>
            </div>
        </div>
    </PageFrame>
</template>
