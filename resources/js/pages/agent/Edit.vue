<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { BookOpen, Brain, SlidersHorizontal } from '@lucide/vue';
import { computed, ref } from 'vue';
import CompanyKnowledgeSection from '@/components/agent/CompanyKnowledgeSection.vue';
import CardFooterBar from '@/components/CardFooterBar.vue';
import FormField from '@/components/FormField.vue';
import FormSection from '@/components/FormSection.vue';
import PageFrame from '@/components/PageFrame.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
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
const activeTab = ref('intelligence');
const testFormId = 'agent-test-key-form';

const selectedProvider = computed(() =>
    props.providers.find((provider) => provider.value === providerValue.value),
);

const breadcrumbs = [
    { title: 'Dashboard', href: dashboard() },
    { title: 'Agente', href: edit() },
];

defineOptions({
    layout: { panels: true },
});
</script>

<template>
    <Head title="Agente" />

    <PageFrame
        :breadcrumbs="breadcrumbs"
        title="Agente"
        description="Escolha quem responde pelo agente e como ele se apresenta"
        body-class="max-w-[944px]"
    >
        <Tabs v-model="activeTab" class="gap-4">
            <TabsList aria-label="Seções do agente">
                <TabsTrigger value="intelligence">
                    <Brain class="size-[18px]" aria-hidden="true" />
                    Inteligência
                </TabsTrigger>
                <TabsTrigger value="behaviour">
                    <SlidersHorizontal class="size-[18px]" aria-hidden="true" />
                    Comportamento
                </TabsTrigger>
                <TabsTrigger value="knowledge">
                    <BookOpen class="size-[18px]" aria-hidden="true" />
                    Conhecimento
                </TabsTrigger>
            </TabsList>

            <Form
                v-bind="update.form()"
                :options="{ preserveScroll: true }"
                :reset-on-success="['api_key']"
                :class="[
                    'overflow-hidden rounded-lg rounded-tl-none border bg-card',
                    activeTab === 'knowledge' && 'hidden',
                ]"
                v-slot="{ errors, processing }"
            >
                <TabsContent value="intelligence" force-mount>
                    <FormSection
                        title="Provedor"
                        description="Qual serviço de IA escreve as respostas."
                    >
                        <FormField
                            v-slot="{ id, invalid, describedBy }"
                            label="Provedor de IA"
                            for="provider"
                            :error="errors.provider"
                        >
                            <Select v-model="providerValue" name="provider">
                                <SelectTrigger
                                    :id="id"
                                    class="w-full"
                                    :aria-invalid="invalid"
                                    :aria-describedby="describedBy"
                                >
                                    <SelectValue
                                        placeholder="Selecione um provedor"
                                    />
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
                        </FormField>

                        <FormField
                            v-if="selectedProvider?.requiresBaseUrl"
                            v-slot="{ id, invalid, describedBy }"
                            label="URL do provedor"
                            for="base_url"
                            hint="Precisa ser um endereço https público. No Azure, use o endpoint do recurso e informe o nome da implantação como modelo. Trocar a URL descarta a chave salva."
                            :error="errors.base_url"
                        >
                            <Input
                                :id="id"
                                name="base_url"
                                type="url"
                                :default-value="settings.base_url ?? ''"
                                placeholder="https://seu-recurso.exemplo.com/v1"
                                :aria-invalid="invalid"
                                :aria-describedby="describedBy"
                            />
                        </FormField>

                        <FormField
                            v-if="selectedProvider?.requiresRegion"
                            v-slot="{ id, invalid, describedBy }"
                            label="Região da AWS"
                            for="region"
                            hint="Use uma chave de API do Amazon Bedrock."
                            :error="errors.region"
                        >
                            <Input
                                :id="id"
                                name="region"
                                :default-value="settings.region ?? ''"
                                placeholder="us-east-1"
                                :aria-invalid="invalid"
                                :aria-describedby="describedBy"
                            />
                        </FormField>

                        <FormField
                            v-slot="{ id, invalid, describedBy }"
                            label="Modelo"
                            for="model"
                            :error="errors.model"
                        >
                            <Input
                                :id="id"
                                name="model"
                                :default-value="settings.model ?? ''"
                                placeholder="Identificador do modelo no provedor"
                                :aria-invalid="invalid"
                                :aria-describedby="describedBy"
                            />
                        </FormField>
                    </FormSection>

                    <FormSection
                        title="Chave de API"
                        description="Fica guardada criptografada."
                    >
                        <FormField
                            v-slot="{ id, invalid, describedBy }"
                            label="Chave de API"
                            for="api_key"
                            hint="A chave é guardada criptografada e não aparece de novo. Deixe em branco para manter a atual. Trocar de provedor exige uma chave nova."
                            :error="errors.api_key"
                        >
                            <PasswordInput
                                :id="id"
                                name="api_key"
                                autocomplete="off"
                                :placeholder="
                                    hasApiKey
                                        ? 'Chave salva'
                                        : 'Cole a chave do provedor'
                                "
                                :aria-invalid="invalid"
                                :aria-describedby="describedBy"
                            />
                        </FormField>

                        <div class="flex flex-wrap items-center gap-3">
                            <Button
                                type="submit"
                                variant="outline"
                                :form="testFormId"
                                :disabled="!canTest"
                            >
                                Testar chave
                            </Button>
                            <p
                                class="text-[13px] font-medium text-muted-foreground"
                            >
                                O teste usa a chave já salva. Salve antes de
                                testar.
                            </p>
                        </div>
                    </FormSection>
                </TabsContent>

                <TabsContent value="behaviour" force-mount>
                    <FormSection
                        title="Personalidade"
                        description="Como o agente se apresenta e fala."
                    >
                        <FormField
                            v-slot="{ id, invalid, describedBy }"
                            label="Nome do agente"
                            for="name"
                            :error="errors.name"
                        >
                            <Input
                                :id="id"
                                name="name"
                                :default-value="settings.name ?? ''"
                                placeholder="Bia"
                                :aria-invalid="invalid"
                                :aria-describedby="describedBy"
                            />
                        </FormField>

                        <FormField
                            v-slot="{ id, invalid, describedBy }"
                            label="Tom de voz"
                            for="tone"
                            :error="errors.tone"
                        >
                            <Input
                                :id="id"
                                name="tone"
                                :default-value="settings.tone ?? ''"
                                placeholder="Cordial e direto"
                                :aria-invalid="invalid"
                                :aria-describedby="describedBy"
                            />
                        </FormField>

                        <FormField
                            v-slot="{ id, invalid, describedBy }"
                            label="Instruções extras"
                            for="instructions"
                            :error="errors.instructions"
                        >
                            <Textarea
                                :id="id"
                                name="instructions"
                                :default-value="settings.instructions ?? ''"
                                placeholder="Nunca prometa prazos de entrega."
                                class="min-h-32"
                                :aria-invalid="invalid"
                                :aria-describedby="describedBy"
                            />
                        </FormField>
                    </FormSection>

                    <FormSection
                        title="Respostas"
                        description="Quando e como o agente envia."
                    >
                        <FormField
                            v-slot="{ id, invalid, describedBy }"
                            label="Modo de resposta padrão"
                            for="default_response_mode"
                            :error="errors.default_response_mode"
                        >
                            <Select
                                name="default_response_mode"
                                :default-value="settings.default_response_mode"
                            >
                                <SelectTrigger
                                    :id="id"
                                    class="w-full"
                                    :aria-invalid="invalid"
                                    :aria-describedby="describedBy"
                                >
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
                        </FormField>

                        <FormField
                            v-slot="{ id, invalid, describedBy }"
                            label="Espera antes de responder (segundos)"
                            for="reply_delay_seconds"
                            hint="A contagem recomeça a cada nova mensagem, para o agente responder tudo de uma vez."
                            :error="errors.reply_delay_seconds"
                        >
                            <Input
                                :id="id"
                                name="reply_delay_seconds"
                                type="number"
                                min="1"
                                max="300"
                                :default-value="settings.reply_delay_seconds"
                                :aria-invalid="invalid"
                                :aria-describedby="describedBy"
                            />
                        </FormField>
                    </FormSection>
                </TabsContent>

                <CardFooterBar>
                    <Button type="submit" :disabled="processing">Salvar</Button>
                </CardFooterBar>
            </Form>

            <Form
                :id="testFormId"
                class="hidden"
                v-bind="test.form()"
                :options="{ preserveScroll: true }"
            />

            <TabsContent value="knowledge" force-mount>
                <CompanyKnowledgeSection :knowledge="knowledge" />
            </TabsContent>
        </Tabs>
    </PageFrame>
</template>
