<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Separator } from '@/components/ui/separator';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { toUrl } from '@/lib/utils';
import { edit as editAppearance } from '@/routes/appearance';
import { edit as editProfile } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import type { NavItem } from '@/types';

const sidebarNavItems: NavItem[] = [
    {
        title: 'Perfil',
        href: editProfile(),
    },
    {
        title: 'Segurança',
        href: editSecurity(),
    },
    {
        title: 'Aparência',
        href: editAppearance(),
    },
];

const { isCurrentOrParentUrl } = useCurrentUrl();
</script>

<template>
    <div class="mx-auto w-full max-w-xl px-4 py-6">
        <Heading
            title="Configurações"
            description="Gerencie seu perfil e as configurações da conta"
        />

        <nav class="flex gap-1" aria-label="Configurações">
            <Button
                v-for="item in sidebarNavItems"
                :key="toUrl(item.href)"
                variant="ghost"
                :class="{ 'bg-muted': isCurrentOrParentUrl(item.href) }"
                as-child
            >
                <Link :href="item.href">
                    <component :is="item.icon" class="h-4 w-4" />
                    {{ item.title }}
                </Link>
            </Button>
        </nav>

        <Separator class="my-6" />

        <section class="space-y-12">
            <slot />
        </section>
    </div>
</template>
