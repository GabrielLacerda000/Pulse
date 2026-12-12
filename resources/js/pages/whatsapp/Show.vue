<script setup lang="ts">
import { Form, Head, router } from '@inertiajs/vue3';
import {
    Activity,
    Clock,
    LogIn,
    LogOut,
    RefreshCw,
    Smartphone,
    TriangleAlert,
} from '@lucide/vue';
import QrcodeVue from 'qrcode.vue';
import { computed, onUnmounted, ref, watch } from 'vue';
import KeyValueRow from '@/components/KeyValueRow.vue';
import PageFrame from '@/components/PageFrame.vue';
import StatusPill from '@/components/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { usePhoneMask } from '@/composables/usePhoneMask';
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

const isPairing = computed(
    () =>
        props.connection?.status === 'qr_required' ||
        props.connection?.status === 'connecting',
);

const retrying = ref(false);

function retry() {
    router.reload({
        only: ['connection', 'error'],
        onStart: () => (retrying.value = true),
        onFinish: () => {
            retrying.value = false;
            schedulePoll();
        },
    });
}

const stepNumberClass =
    'grid size-7 shrink-0 place-items-center rounded-full bg-accent text-sm font-bold text-action-text';
const cardClass =
    'flex flex-col gap-4 rounded-lg border bg-card px-4 py-5 md:px-6';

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
        :description="
            isPairing
                ? 'Conecte o número usado nas suas campanhas'
                : 'Conecte e gerencie o número usado nas suas campanhas'
        "
        body-class="max-w-[944px]"
    >
        <!-- Erro ao falar com o WhatsApp -->
        <section v-if="props.error" :class="cardClass">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-lg leading-6 font-[650] tracking-tight">
                    Não conseguimos conectar
                </h2>
                <StatusPill tone="danger" :icon="TriangleAlert"
                    >Erro</StatusPill
                >
            </div>
            <div
                role="alert"
                class="flex items-start gap-3 rounded-md border border-l-4 border-input border-l-danger px-4 py-3"
            >
                <TriangleAlert class="size-5 shrink-0 text-danger" />
                <div class="min-w-0 text-sm">
                    <p class="font-semibold">
                        Não foi possível falar com o WhatsApp
                    </p>
                    <p class="break-words text-muted-foreground">
                        {{ props.error }}
                    </p>
                </div>
            </div>
            <Button :disabled="retrying" @click="retry">
                <Spinner v-if="retrying" />
                <RefreshCw v-else class="size-4" />
                Tentar de novo
            </Button>
        </section>

        <!-- Conectado -->
        <section
            v-else-if="props.connection?.status === 'connected'"
            :class="cardClass"
        >
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-3.5">
                    <span
                        class="grid size-12 shrink-0 place-items-center rounded-lg bg-accent text-action-text"
                    >
                        <Smartphone class="size-6" />
                    </span>
                    <div>
                        <h2 class="text-lg leading-6 font-[650] tracking-tight">
                            {{ formattedPhone }}
                        </h2>
                        <p class="text-sm text-muted-foreground">
                            Número conectado
                        </p>
                    </div>
                </div>
                <StatusPill tone="success">Conectado</StatusPill>
            </div>

            <dl class="border-t pt-1.5">
                <KeyValueRow
                    label="Status"
                    value="Pronto para enviar mensagens"
                />
                <KeyValueRow label="Atualizado" value="Agora" />
            </dl>

            <div
                class="flex flex-wrap items-center justify-between gap-3 border-t pt-3.5"
            >
                <p class="max-w-md text-sm text-muted-foreground">
                    Ao desconectar, os envios e as respostas do agente param até
                    você conectar de novo.
                </p>
                <Form
                    v-bind="disconnect.form()"
                    :options="{ preserveScroll: true }"
                    v-slot="{ processing }"
                >
                    <Button
                        variant="outline"
                        class="text-danger hover:text-danger"
                        :disabled="processing"
                    >
                        <Spinner v-if="processing" />
                        <LogOut v-else class="size-4" />
                        Desconectar
                    </Button>
                </Form>
            </div>
        </section>

        <!-- Aguardando leitura do QR Code -->
        <section
            v-else-if="isPairing && props.connection?.qr"
            class="flex flex-col items-center gap-8 rounded-lg border bg-card px-4 py-5 md:flex-row md:px-6"
        >
            <div class="flex flex-col items-center gap-2.5">
                <div class="rounded-md border border-input bg-white p-3">
                    <QrcodeVue
                        :value="props.connection.qr"
                        :size="232"
                        :margin="2"
                        level="L"
                        background="#ffffff"
                        foreground="#000000"
                        class="h-auto max-w-full"
                    />
                </div>
                <p class="text-sm text-muted-foreground">
                    O código é atualizado sozinho
                </p>
            </div>

            <div class="flex min-w-0 flex-1 flex-col items-start gap-4">
                <StatusPill tone="attention" :icon="Clock">
                    Aguardando leitura
                </StatusPill>
                <ol class="flex flex-col gap-3">
                    <li class="flex items-start gap-3">
                        <span :class="stepNumberClass" aria-hidden="true"
                            >1</span
                        >
                        <span
                            >Abra o WhatsApp no celular do número que vai
                            enviar.</span
                        >
                    </li>
                    <li class="flex items-start gap-3">
                        <span :class="stepNumberClass" aria-hidden="true"
                            >2</span
                        >
                        <span
                            >Toque em <strong>Configurações</strong> e depois em
                            <strong>Aparelhos conectados</strong>.</span
                        >
                    </li>
                    <li class="flex items-start gap-3">
                        <span :class="stepNumberClass" aria-hidden="true"
                            >3</span
                        >
                        <span
                            >Toque em <strong>Conectar um aparelho</strong> e
                            aponte a câmera para este QR code.</span
                        >
                    </li>
                </ol>
                <Form
                    v-bind="disconnect.form()"
                    :options="{ preserveScroll: true }"
                    v-slot="{ processing }"
                >
                    <Button variant="outline" :disabled="processing">
                        <Spinner v-if="processing" />
                        Cancelar
                    </Button>
                </Form>
            </div>
        </section>

        <!-- Conectando -->
        <section v-else-if="isPairing" :class="cardClass">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-lg leading-6 font-[650] tracking-tight">
                    Conectando
                </h2>
                <StatusPill tone="action" :icon="RefreshCw">
                    Conectando
                </StatusPill>
            </div>
            <div class="flex flex-col items-center gap-2.5 py-6 text-center">
                <Activity class="size-10 animate-pulse text-primary" />
                <p class="font-semibold">Conectando o número…</p>
                <p class="text-sm text-muted-foreground">
                    Pode levar até 30 segundos. Não feche esta página.
                </p>
            </div>
            <Form
                v-bind="disconnect.form()"
                :options="{ preserveScroll: true }"
                v-slot="{ processing }"
                class="self-center"
            >
                <Button variant="outline" :disabled="processing">
                    <Spinner v-if="processing" />
                    Cancelar
                </Button>
            </Form>
        </section>

        <!-- Desconectado / Sessão encerrada -->
        <section v-else-if="props.connection" :class="cardClass">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-3.5">
                    <span
                        class="grid size-12 shrink-0 place-items-center rounded-lg bg-secondary text-muted-foreground"
                    >
                        <Smartphone class="size-6" />
                    </span>
                    <div>
                        <h2 class="text-lg leading-6 font-[650] tracking-tight">
                            WhatsApp não conectado
                        </h2>
                        <p class="text-sm text-muted-foreground">
                            Conecte um número para começar a enviar campanhas.
                        </p>
                    </div>
                </div>
                <StatusPill
                    v-if="props.connection.status === 'logged_out'"
                    tone="danger"
                    :icon="TriangleAlert"
                >
                    Sessão encerrada
                </StatusPill>
                <StatusPill v-else>Desconectado</StatusPill>
            </div>

            <div
                v-if="props.connection.status === 'logged_out'"
                role="alert"
                class="rounded-md border border-l-4 border-input border-l-danger px-4 py-3 text-sm"
            >
                <p class="font-semibold">Sessão encerrada no celular</p>
                <p class="text-muted-foreground">
                    A conexão foi encerrada no WhatsApp do celular. Conecte de
                    novo e leia o QR code.
                </p>
            </div>

            <Form
                v-bind="connect.form()"
                :options="{ preserveScroll: true }"
                v-slot="{ processing }"
                class="border-t pt-3.5"
            >
                <Button class="w-full sm:w-auto" :disabled="processing">
                    <Spinner v-if="processing" />
                    <LogIn v-else class="size-4" />
                    Conectar WhatsApp
                </Button>
            </Form>
        </section>
    </PageFrame>
</template>
