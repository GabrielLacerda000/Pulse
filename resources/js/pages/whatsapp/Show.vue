<script setup lang="ts">
import { Form, Head, router } from '@inertiajs/vue3';
import { AlertTriangle, LogIn, LogOut, MessageCircle } from '@lucide/vue';
import QrcodeVue from 'qrcode.vue';
import { computed, onUnmounted, watch } from 'vue';
import KeyValueRow from '@/components/KeyValueRow.vue';
import PageFrame from '@/components/PageFrame.vue';
import StatusPill from '@/components/StatusPill.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Spinner } from '@/components/ui/spinner';
import { usePhoneMask } from '@/composables/usePhoneMask';
import { WHATSAPP_STATUS_LABELS } from '@/constants/whatsAppStatus';
import { dashboard } from '@/routes';
import { connect, disconnect, show } from '@/routes/whatsapp';
import type { WhatsAppConnection } from '@/types';

const props = defineProps<{
    connection: WhatsAppConnection | null;
    error: string | null;
}>();

const { formatPhoneDisplay } = usePhoneMask();

const formattedPhone = computed(() => {
    if (!props.connection?.phone) {
        return '';
    }

    return `+55 ${formatPhoneDisplay(props.connection.phone)}`;
});

const breadcrumbs = [
    { title: 'Dashboard', href: dashboard() },
    { title: 'WhatsApp', href: show() },
];

defineOptions({
    layout: { panels: true },
});

const STATUS_TONES = {
    connected: 'success',
    connecting: 'attention',
    qr_required: 'action',
    disconnected: 'neutral',
    logged_out: 'danger',
} as const;

const cardTitle = computed(() => {
    if (!props.connection) {
        return 'WhatsApp';
    }

    return props.connection.status === 'qr_required' ||
        props.connection.status === 'connecting'
        ? 'Conectar WhatsApp'
        : 'WhatsApp';
});

const POLL_STATUSES: WhatsAppConnection['status'][] = [
    'connecting',
    'qr_required',
];

let pollTimer: ReturnType<typeof setTimeout> | null = null;

function clearPoll() {
    if (pollTimer) {
        clearTimeout(pollTimer);
        pollTimer = null;
    }
}

function schedulePoll() {
    clearPoll();

    if (!props.connection || !POLL_STATUSES.includes(props.connection.status)) {
        return;
    }

    pollTimer = setTimeout(() => {
        router.reload({
            only: ['connection', 'error'],
            onFinish: schedulePoll,
        });
    }, 3000);
}

watch(
    () => props.connection?.status,
    () => schedulePoll(),
    { immediate: true },
);

onUnmounted(clearPoll);
</script>

<template>
    <Head title="WhatsApp" />

    <PageFrame
        :breadcrumbs="breadcrumbs"
        title="WhatsApp"
        description="Conecte e gerencie o número usado nas suas campanhas."
        body-class="max-w-xl"
    >
        <Alert v-if="props.error" variant="destructive">
            <AlertTriangle />
            <AlertTitle>Não foi possível falar com o WhatsApp</AlertTitle>
            <AlertDescription>{{ props.error }}</AlertDescription>
        </Alert>

        <template v-else-if="props.connection">
            <Card>
                <CardHeader class="flex flex-row items-center justify-between">
                    <CardTitle class="text-lg font-[650]">{{ cardTitle }}</CardTitle>
                    <StatusPill :tone="STATUS_TONES[props.connection.status]">
                        {{ WHATSAPP_STATUS_LABELS[props.connection.status] }}
                    </StatusPill>
                </CardHeader>
                <CardContent class="flex flex-col gap-4">
                    <!-- Conectado -->
                    <template v-if="props.connection.status === 'connected'">
                        <div class="flex items-center gap-3">
                            <span
                                class="flex size-12 items-center justify-center rounded-full bg-success-soft"
                            >
                                <MessageCircle class="size-6 text-success" />
                            </span>
                            <div>
                                <p class="text-lg font-[650]">
                                    {{ formattedPhone }}
                                </p>
                                <p class="text-sm text-muted-foreground">
                                    Número conectado
                                </p>
                            </div>
                        </div>

                        <dl class="divide-y">
                            <KeyValueRow label="Status">
                                <StatusPill tone="success">Conectado</StatusPill>
                            </KeyValueRow>
                            <KeyValueRow
                                label="Número"
                                :value="formattedPhone"
                            />
                            <KeyValueRow
                                label="Atualizado"
                                value="Agora"
                            />
                        </dl>

                        <p class="text-sm text-muted-foreground">
                            Ao desconectar, os envios e as respostas do agente
                            param até você conectar de novo.
                        </p>

                        <div class="flex justify-end">
                            <Form
                                v-bind="disconnect.form()"
                                :options="{ preserveScroll: true }"
                                v-slot="{ processing }"
                            >
                                <Button
                                    variant="outline"
                                    :disabled="processing"
                                >
                                    <Spinner v-if="processing" />
                                    <LogOut v-else class="size-4" />
                                    Desconectar
                                </Button>
                            </Form>
                        </div>
                    </template>

                    <!-- Desconectado / Sessão encerrada -->
                    <template
                        v-else-if="
                            props.connection.status === 'disconnected' ||
                            props.connection.status === 'logged_out'
                        "
                    >
                        <Alert v-if="props.connection.status === 'logged_out'">
                            <AlertTriangle />
                            <AlertTitle>Sessão encerrada no celular</AlertTitle>
                            <AlertDescription>
                                A conexão foi encerrada de fato (ex: número
                                removido no WhatsApp do celular). Conecte
                                novamente e escaneie o QR Code para
                                reautenticar.
                            </AlertDescription>
                        </Alert>

                        <div
                            class="flex flex-col items-center gap-3 py-6 text-center"
                        >
                            <div
                                class="flex size-16 items-center justify-center rounded-full bg-secondary"
                            >
                                <MessageCircle
                                    class="size-8 text-muted-foreground"
                                />
                            </div>
                            <p class="text-sm font-medium text-foreground">
                                WhatsApp não conectado
                            </p>
                            <p class="max-w-xs text-sm text-muted-foreground">
                                Conecte um número para começar a enviar
                                campanhas.
                            </p>
                        </div>

                        <div class="flex justify-center">
                            <Form
                                v-bind="connect.form()"
                                :options="{ preserveScroll: true }"
                                v-slot="{ processing }"
                            >
                                <Button
                                   
                                    :disabled="processing"
                                >
                                    <Spinner v-if="processing" />
                                    <LogIn v-else class="size-4" />
                                    Conectar WhatsApp
                                </Button>
                            </Form>
                        </div>
                    </template>

                    <!-- QR Code / conectando -->
                    <template v-else>
                        <div
                            class="flex flex-col items-center gap-4 rounded-lg border bg-secondary p-6"
                        >
                            <div
                                v-if="props.connection.qr"
                                class="rounded-lg bg-white p-2"
                            >
                                <QrcodeVue
                                    :value="props.connection.qr"
                                    :size="280"
                                    :margin="4"
                                    level="L"
                                    background="#ffffff"
                                    foreground="#000000"
                                />
                            </div>
                            <Spinner v-else class="size-6" />

                            <p
                                class="text-center text-sm font-medium text-foreground"
                            >
                                {{
                                    props.connection.qr
                                        ? 'Escaneie o código com seu celular'
                                        : 'Gerando QR Code, aguarde...'
                                }}
                            </p>

                            <ol
                                v-if="props.connection.qr"
                                class="w-full max-w-xs list-decimal space-y-1 pl-5 text-sm text-muted-foreground"
                            >
                                <li>Abra o WhatsApp</li>
                                <li>Acesse Aparelhos conectados</li>
                                <li>Toque em Conectar aparelho</li>
                                <li>Escaneie este código</li>
                            </ol>
                        </div>

                        <div class="flex justify-center">
                            <Form
                                v-bind="disconnect.form()"
                                :options="{ preserveScroll: true }"
                                v-slot="{ processing }"
                            >
                                <Button
                                    variant="outline"
                                   
                                    :disabled="processing"
                                >
                                    <Spinner v-if="processing" />
                                    Cancelar
                                </Button>
                            </Form>
                        </div>
                    </template>
                </CardContent>
            </Card>
        </template>
    </PageFrame>
</template>
