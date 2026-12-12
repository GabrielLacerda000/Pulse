<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import AppLogo from '@/components/AppLogo.vue';
import { Button } from '@/components/ui/button';
import { dashboard, login, register } from '@/routes';
</script>

<template>
    <Head title="Bem-vindo" />
    <div
        class="flex min-h-screen flex-col items-center justify-center gap-6 bg-background p-4 text-foreground sm:p-6"
    >
        <div class="flex items-center gap-1">
            <AppLogo />
        </div>

        <main
            class="flex w-full max-w-2xl flex-col items-center gap-8 rounded-lg border bg-card px-5 py-10 text-center sm:px-12 sm:py-12"
        >
            <!-- The pulse: two rounded beats, one large and one small. -->
            <svg
                width="128"
                height="80"
                viewBox="0 0 48 30"
                fill="none"
                aria-hidden="true"
                class="text-primary"
            >
                <path
                    d="M2 22 H9 C13 22 13 8 18 8 S23 22 27 22 C30 22 30 15 33.5 15 S37 22 40 22 H46"
                    stroke="currentColor"
                    stroke-width="1.8"
                    stroke-linecap="round"
                />
            </svg>

            <div class="flex max-w-xl flex-col gap-3">
                <h1
                    class="text-3xl font-[650] tracking-tight text-balance sm:text-4xl"
                >
                    Seu pipeline comercial, organizado.
                </h1>
                <p class="text-balance text-muted-foreground">
                    Gerencie leads, acompanhe oportunidades e mantenha seu
                    processo de vendas sob controle.
                </p>
            </div>

            <div
                class="flex w-full flex-col gap-3 sm:w-auto sm:flex-row sm:justify-center"
            >
                <Button v-if="$page.props.auth.user" as-child size="lg">
                    <Link :href="dashboard()">Ir para o painel</Link>
                </Button>
                <template v-else>
                    <Button as-child size="lg">
                        <Link :href="login()">Entrar</Link>
                    </Button>
                    <Button as-child variant="outline" size="lg">
                        <Link :href="register()">Criar conta</Link>
                    </Button>
                </template>
            </div>
        </main>
    </div>
</template>
