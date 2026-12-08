<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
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
import { edit, update } from '@/routes/agent';
import type { AgentSettings, AiProviderOption } from '@/types';

defineProps<{
    settings: AgentSettings;
    hasApiKey: boolean;
    providers: AiProviderOption[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Agente', href: edit() }],
    },
});
</script>

<template>
    <Head title="Agente" />

    <h1 class="sr-only">Configurações do agente</h1>

    <div class="flex flex-col space-y-6">
        <Heading
            variant="small"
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
                <Select
                    name="provider"
                    :default-value="settings.provider ?? undefined"
                >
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

            <Button type="submit" :disabled="processing">Salvar</Button>
        </Form>
    </div>
</template>
