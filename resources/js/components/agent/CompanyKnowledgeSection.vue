<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { update } from '@/routes/agent/knowledge';
import { destroy, store } from '@/routes/agent/knowledge/documents';
import type { CompanyKnowledge } from '@/types';

const props = defineProps<{
    knowledge: CompanyKnowledge;
}>();

const isFileTooLarge = ref(false);

/**
 * Checked here too: a file far over the limit is refused by PHP before the
 * request reaches validation.
 */
function checkFileSize(event: Event): void {
    const file = (event.target as HTMLInputElement).files?.[0];

    isFileTooLarge.value =
        !!file && file.size > props.knowledge.maxPdfKilobytes * 1024;
}

function formatNumber(value: number): string {
    return value.toLocaleString('pt-BR');
}
</script>

<template>
    <section class="space-y-6 border-t pt-6">
        <Heading
            variant="small"
            title="Conhecimento da empresa"
            description="O que o agente sabe sobre o seu negócio para responder"
        />

        <p class="text-sm text-muted-foreground">
            {{ formatNumber(knowledge.characters) }} de
            {{ formatNumber(knowledge.maxCharacters) }} caracteres usados, entre
            o texto e os PDFs.
        </p>

        <Form
            v-bind="update.form()"
            :options="{ preserveScroll: true }"
            class="space-y-4"
            v-slot="{ errors, processing }"
        >
            <div class="grid gap-2">
                <Label for="knowledge_content">Texto sobre a empresa</Label>
                <Textarea
                    id="knowledge_content"
                    name="content"
                    :default-value="knowledge.text ?? ''"
                    placeholder="Produtos, preços, horários, endereço, perguntas frequentes…"
                    class="max-h-96 min-h-40"
                />
                <InputError :message="errors.content" />
            </div>

            <Button type="submit" :disabled="processing">Salvar texto</Button>
        </Form>

        <Form
            v-bind="store.form()"
            :options="{ preserveScroll: true }"
            reset-on-success
            class="space-y-4"
            v-slot="{ errors, processing }"
        >
            <div class="grid gap-2">
                <Label for="knowledge_file">Adicionar PDF</Label>
                <Input
                    id="knowledge_file"
                    name="file"
                    type="file"
                    accept="application/pdf,.pdf"
                    required
                    @change="checkFileSize"
                />
                <p class="text-sm text-muted-foreground">
                    Até {{ knowledge.maxPdfKilobytes / 1024 }} MB, com texto
                    selecionável. Apenas o texto é guardado.
                </p>
                <InputError
                    :message="
                        isFileTooLarge
                            ? `O PDF passa do limite de ${knowledge.maxPdfKilobytes / 1024} MB.`
                            : errors.file
                    "
                />
            </div>

            <Button
                type="submit"
                variant="outline"
                :disabled="processing || isFileTooLarge"
            >
                {{ processing ? 'Lendo o PDF…' : 'Enviar PDF' }}
            </Button>
        </Form>

        <ul v-if="knowledge.documents.length" class="space-y-3">
            <li
                v-for="document in knowledge.documents"
                :key="document.id"
                class="space-y-2 rounded-md border p-3"
            >
                <div class="flex items-center justify-between gap-3">
                    <span class="text-sm font-medium break-all">
                        {{ document.file_name }}
                    </span>
                    <Form
                        v-bind="destroy.form(document.id)"
                        :options="{ preserveScroll: true }"
                        v-slot="{ processing }"
                    >
                        <Button
                            type="submit"
                            variant="ghost"
                            size="sm"
                            :disabled="processing"
                        >
                            Remover
                        </Button>
                    </Form>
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
    </section>
</template>
