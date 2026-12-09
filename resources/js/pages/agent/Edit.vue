<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import CompanyKnowledgeSection from '@/components/agent/CompanyKnowledgeSection.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import {
    RESPONSE_MODE_LABELS,
    RESPONSE_MODE_ORDER,
} from '@/constants/responseMode';
import { dashboard } from '@/routes';
import { edit, test, update } from '@/routes/agent';
import type {
    AgentSettings,
    AiProviderOption,
    CompanyKnowledge,
} from '@/types';

const props = defineProps<{
    settings: AgentSettings;
    hasApiKey: boolean;
    canTest: boolean;
    providers: AiProviderOption[];
    knowledge: CompanyKnowledge;
}>();

const providerValue = ref(props.settings.provider ?? undefined);

const selectedProvider = computed(() =>
    props.providers.find((provider) => provider.value === providerValue.value),
);

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Agente', href: edit() },
        ],
    },
});
</script>

<template>
    <Head title="Agente" />

    <div class="mx-auto flex w-full max-w-xl flex-col space-y-6 p-6">
        <Heading
            title="Agente"
            description="Escolha quem responde pelo agente e como ele se apresenta"
        />

        <Form
            v-bind="update.form()"
            :options="{ preserveScroll: true }"
            :reset-on-success="['api_key']"
            class="space-y-6"
            v-slot="{ errors, processing }"
        >
            <div class="grid gap-2">
                <Label for="provider">Provedor de IA</Label>
                <Select v-model="providerValue" name="provider">
                    <SelectTrigger id="provider" class="w-full">
                        <SelectValue placeholder="Selecione um provedor" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem
                            v-for="provider in providers"
                            :key="provider.value"
                            :value="provider.value"
                        >
                            {{ provider.label }}
                        </SelectItem>
                    </SelectContent>
                </Select>
                <InputError :message="errors.provider" />
            </div>

            <div v-if="selectedProvider?.requiresBaseUrl" class="grid gap-2">
                <Label for="base_url">URL do provedor</Label>
                <Input
                    id="base_url"
                    name="base_url"
                    type="url"
                    :default-value="settings.base_url ?? ''"
                    placeholder="https://seu-recurso.exemplo.com/v1"
                />
                <p class="text-sm text-muted-foreground">
                    Precisa ser um endereço https público. No Azure, use o
                    endpoint do recurso e informe o nome da implantação como
                    modelo. Trocar a URL descarta a chave salva.
                </p>
                <InputError :message="errors.base_url" />
            </div>

            <div v-if="selectedProvider?.requiresRegion" class="grid gap-2">
                <Label for="region">Região da AWS</Label>
                <Input
                    id="region"
                    name="region"
                    :default-value="settings.region ?? ''"
                    placeholder="us-east-1"
                />
                <p class="text-sm text-muted-foreground">
                    Use uma chave de API do Amazon Bedrock.
                </p>
                <InputError :message="errors.region" />
            </div>

            <div class="grid gap-2">
                <Label for="model">Modelo</Label>
                <Input
                    id="model"
                    name="model"
                    :default-value="settings.model ?? ''"
                    placeholder="Identificador do modelo no provedor"
                />
                <InputError :message="errors.model" />
            </div>

            <div class="grid gap-2">
                <Label for="api_key">Chave de API</Label>
                <PasswordInput
                    id="api_key"
                    name="api_key"
                    autocomplete="off"
                    :placeholder="
                        hasApiKey ? 'Chave salva' : 'Cole a chave do provedor'
                    "
                />
                <p class="text-sm text-muted-foreground">
                    A chave é guardada criptografada e não é exibida novamente.
                    Deixe em branco para manter a atual; trocar de provedor
                    exige uma nova chave.
                </p>
                <InputError :message="errors.api_key" />
            </div>

            <div class="grid gap-2">
                <Label for="name">Nome do agente</Label>
                <Input
                    id="name"
                    name="name"
                    :default-value="settings.name ?? ''"
                    placeholder="Bia"
                />
                <InputError :message="errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="tone">Tom de voz</Label>
                <Input
                    id="tone"
                    name="tone"
                    :default-value="settings.tone ?? ''"
                    placeholder="Cordial e direto"
                />
                <InputError :message="errors.tone" />
            </div>

            <div class="grid gap-2">
                <Label for="instructions">Instruções extras</Label>
                <Textarea
                    id="instructions"
                    name="instructions"
                    :default-value="settings.instructions ?? ''"
                    placeholder="Nunca prometa prazos de entrega."
                    class="min-h-32"
                />
                <InputError :message="errors.instructions" />
            </div>

            <div class="grid gap-2">
                <Label for="default_response_mode">
                    Modo de resposta padrão
                </Label>
                <Select
                    name="default_response_mode"
                    :default-value="settings.default_response_mode"
                >
                    <SelectTrigger id="default_response_mode" class="w-full">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem
                            v-for="mode in RESPONSE_MODE_ORDER"
                            :key="mode"
                            :value="mode"
                        >
                            {{ RESPONSE_MODE_LABELS[mode] }}
                        </SelectItem>
                    </SelectContent>
                </Select>
                <InputError :message="errors.default_response_mode" />
            </div>

            <div class="grid gap-2">
                <Label for="reply_delay_seconds">
                    Espera antes de responder (segundos)
                </Label>
                <Input
                    id="reply_delay_seconds"
                    name="reply_delay_seconds"
                    type="number"
                    min="1"
                    max="300"
                    :default-value="settings.reply_delay_seconds"
                />
                <p class="text-sm text-muted-foreground">
                    A contagem recomeça a cada nova mensagem, para o agente
                    responder tudo de uma vez.
                </p>
                <InputError :message="errors.reply_delay_seconds" />
            </div>

            <Button type="submit" :disabled="processing">Salvar</Button>
        </Form>

        <Form
            v-bind="test.form()"
            :options="{ preserveScroll: true }"
            class="space-y-2 border-t pt-6"
            v-slot="{ processing }"
        >
            <Button
                type="submit"
                variant="outline"
                :disabled="processing || !canTest"
            >
                {{ processing ? 'Testando…' : 'Testar chave' }}
            </Button>
            <p class="text-sm text-muted-foreground">
                O teste usa as configurações salvas: salve antes de testar.
            </p>
        </Form>

        <CompanyKnowledgeSection :knowledge="knowledge" />
    </div>
</template>
