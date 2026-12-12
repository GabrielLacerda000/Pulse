<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { FileQuestion, Lock, ServerCrash, TriangleAlert } from '@lucide/vue';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';

const props = defineProps<{
    status: number;
    requestId?: string | null;
    /** False after a submit: reloading would not send it again. */
    canReload?: boolean;
}>();

const content = computed(() => {
    return (
        {
            403: {
                icon: Lock,
                tone: 'danger',
                title: 'Acesso negado',
                description: 'Você não tem permissão para acessar esta página.',
            },
            404: {
                icon: FileQuestion,
                tone: 'attention',
                title: 'Página não encontrada',
                description:
                    'A página que você procura não existe ou foi movida.',
            },
            419: {
                icon: TriangleAlert,
                tone: 'attention',
                title: 'Sessão expirada',
                description: 'Sua sessão expirou. Tente novamente.',
                canRetry: true,
            },
            500: {
                icon: ServerCrash,
                tone: 'danger',
                title: 'Algo deu errado',
                description:
                    'Ocorreu um erro inesperado no servidor. Nossa equipe já foi notificada, tente novamente em instantes.',
                canRetry: true,
            },
            503: {
                icon: ServerCrash,
                tone: 'attention',
                title: 'Manutenção em andamento',
                description:
                    'Estamos em manutenção rápida. Volte em alguns minutos.',
                canRetry: true,
                // Only maintenance can promise this: a 500 may have failed
                // half-way through saving, and a 419 dropped what was sent.
                // After a submit, what was typed is gone too.
                reassurance: 'Seus dados não foram perdidos.',
            },
        }[props.status] ?? {
            icon: TriangleAlert,
            tone: 'danger',
            title: 'Algo deu errado',
            description:
                'Ocorreu um erro inesperado. Tente novamente em instantes.',
            canRetry: true,
        }
    );
});

const toneClass = computed(() =>
    content.value.tone === 'danger'
        ? 'bg-danger-soft text-danger'
        : 'bg-attention-soft text-attention',
);

const offersRetry = computed(
    () => content.value.canRetry === true && props.canReload === true,
);

function retry(): void {
    window.location.reload();
}
</script>

<template>
    <Head :title="content.title" />

    <div
        class="flex min-h-screen flex-col items-center justify-center gap-6 bg-background p-4 text-foreground sm:p-6"
    >
        <div class="flex items-center gap-1">
            <AppLogo />
        </div>

        <main
            class="flex w-full max-w-lg flex-col items-center gap-6 rounded-lg border bg-card px-5 py-10 text-center sm:px-10"
        >
            <div
                :class="[
                    'flex size-16 items-center justify-center rounded-full',
                    toneClass,
                ]"
            >
                <component
                    :is="content.icon"
                    class="size-8"
                    :stroke-width="1.75"
                    aria-hidden="true"
                />
            </div>

            <div class="flex flex-col gap-2">
                <h1 class="text-2xl font-[650] tracking-tight">
                    {{ content.title }}
                </h1>
                <p class="text-balance text-muted-foreground">
                    {{ content.description }}
                </p>
                <p
                    v-if="content.reassurance && canReload"
                    class="font-semibold"
                >
                    {{ content.reassurance }}
                </p>
                <p
                    v-if="requestId"
                    class="text-sm break-all text-muted-foreground"
                    data-test="request-id"
                >
                    Código do erro:
                    <span class="font-mono select-all">{{ requestId }}</span>
                </p>
            </div>

            <div
                class="flex w-full flex-col gap-3 sm:w-auto sm:flex-row sm:justify-center"
            >
                <Button v-if="offersRetry" size="lg" @click="retry">
                    Tentar de novo
                </Button>
                <Button
                    as-child
                    size="lg"
                    :variant="offersRetry ? 'outline' : 'default'"
                >
                    <Link :href="dashboard()">Voltar para o início</Link>
                </Button>
            </div>
        </main>
    </div>
</template>
