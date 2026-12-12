<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { FileUp, Upload } from '@lucide/vue';
import { ref } from 'vue';
import CardFooterBar from '@/components/CardFooterBar.vue';
import FormField from '@/components/FormField.vue';
import FormSection from '@/components/FormSection.vue';
import ProgressMeter from '@/components/ProgressMeter.vue';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { update } from '@/routes/agent/knowledge';
import { destroy, store } from '@/routes/agent/knowledge/documents';
import type { CompanyKnowledge } from '@/types';

const props = defineProps<{
    knowledge: CompanyKnowledge;
}>();

const isFileTooLarge = ref(false);
const fileName = ref('');

/**
 * Checked here too: a file far over the limit is refused by PHP before the
 * request reaches validation.
 */
function checkFile(event: Event): void {
    const file = (event.target as HTMLInputElement).files?.[0];

    fileName.value = file?.name ?? '';

    isFileTooLarge.value =
        !!file && file.size > props.knowledge.maxPdfKilobytes * 1024;
}

function formatNumber(value: number): string {
    return value.toLocaleString('pt-BR');
}
</script>

<template>
    <div class="flex flex-col gap-4">
        <Form
            v-bind="update.form()"
            :options="{ preserveScroll: true }"
            class="overflow-hidden rounded-lg rounded-tl-none border bg-card"
            v-slot="{ errors, processing }"
        >
            <FormSection
                title="Texto"
                description="O que o agente sabe sobre o seu negócio para responder."
            >
                <div class="flex flex-col gap-1.5">
                    <div class="flex flex-wrap justify-between gap-2 text-sm">
                        <span class="font-semibold">
                            {{ formatNumber(knowledge.characters) }} de
                            {{ formatNumber(knowledge.maxCharacters) }}
                            caracteres
                        </span>
                        <span class="text-muted-foreground">
                            entre texto e PDFs
                        </span>
                    </div>
                    <ProgressMeter
                        :value="
                            (knowledge.characters / knowledge.maxCharacters) *
                            100
                        "
                        label="Caracteres usados"
                    />
                </div>

                <FormField
                    v-slot="{ id, invalid, describedBy }"
                    label="Texto sobre a empresa"
                    for="knowledge_content"
                    :error="errors.content"
                >
                    <Textarea
                        :id="id"
                        name="content"
                        :default-value="knowledge.text ?? ''"
                        placeholder="Produtos, preços, horários, endereço, perguntas frequentes…"
                        class="max-h-96 min-h-40"
                        :aria-invalid="invalid"
                        :aria-describedby="describedBy"
                    />
                </FormField>
            </FormSection>

            <CardFooterBar>
                <Button type="submit" :disabled="processing">
                    Salvar texto
                </Button>
            </CardFooterBar>
        </Form>

        <Form
            v-bind="store.form()"
            :options="{ preserveScroll: true }"
            reset-on-success
            :on-success="() => (fileName = '')"
            class="overflow-hidden rounded-lg border bg-card"
            v-slot="{ errors, processing }"
        >
            <FormSection
                title="PDF"
                description="Catálogos, preços e perguntas frequentes."
            >
                <FormField
                    v-slot="{ id, invalid, describedBy }"
                    label="Adicionar PDF"
                    for="knowledge_file"
                    :hint="`Até ${knowledge.maxPdfKilobytes / 1024} MB, com texto selecionável. Só o texto é guardado.`"
                    :error="
                        isFileTooLarge
                            ? `O PDF passa do limite de ${knowledge.maxPdfKilobytes / 1024} MB.`
                            : errors.file
                    "
                >
                    <!-- The invisible input covers the box, so click and drop stay native. -->
                    <div
                        class="relative flex min-h-11 items-center gap-3 rounded-md border border-dashed bg-card px-3.5 py-2.5 text-sm focus-within:ring-2 focus-within:ring-ring"
                        :class="invalid ? 'border-destructive' : 'border-input'"
                    >
                        <FileUp class="size-5 shrink-0" aria-hidden="true" />
                        <span
                            class="font-semibold whitespace-nowrap text-action-text"
                            aria-hidden="true"
                        >
                            Escolher arquivo
                        </span>
                        <span class="truncate text-muted-foreground">
                            {{ fileName || 'Nenhum arquivo escolhido' }}
                        </span>
                        <input
                            :id="id"
                            name="file"
                            type="file"
                            accept="application/pdf,.pdf"
                            required
                            class="absolute inset-0 w-full cursor-pointer opacity-0"
                            :aria-invalid="invalid"
                            :aria-describedby="describedBy"
                            @change="checkFile"
                        />
                    </div>
                </FormField>

                <ul v-if="knowledge.documents.length" class="space-y-3">
                    <li
                        v-for="document in knowledge.documents"
                        :key="document.id"
                        class="space-y-2 rounded-md border bg-card p-3"
                    >
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-sm font-medium break-all">
                                {{ document.file_name }}
                            </span>
                            <Button
                                type="submit"
                                variant="ghost"
                                size="sm"
                                :form="`remove-document-${document.id}`"
                            >
                                Remover
                            </Button>
                        </div>

                        <details>
                            <summary
                                class="cursor-pointer text-sm text-muted-foreground"
                            >
                                Revisar texto extraído
                            </summary>
                            <p
                                class="mt-2 max-h-64 overflow-y-auto text-sm break-words whitespace-pre-wrap"
                            >
                                {{ document.content }}
                            </p>
                        </details>
                    </li>
                </ul>
            </FormSection>

            <CardFooterBar>
                <Button
                    type="submit"
                    variant="outline"
                    :disabled="processing || isFileTooLarge"
                >
                    <Upload class="size-4" />
                    {{ processing ? 'Lendo o PDF…' : 'Enviar PDF' }}
                </Button>
            </CardFooterBar>
        </Form>

        <Form
            v-for="document in knowledge.documents"
            :id="`remove-document-${document.id}`"
            :key="document.id"
            v-bind="destroy.form(document.id)"
            :options="{ preserveScroll: true }"
        />
    </div>
</template>
