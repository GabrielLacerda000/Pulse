<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import PageFrame from '@/components/PageFrame.vue';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { toUrl } from '@/lib/utils';
import { edit as editAppearance } from '@/routes/appearance';
import { edit as editProfile } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import type { BreadcrumbItem, NavItem } from '@/types';

defineProps<{
    breadcrumbs?: BreadcrumbItem[];
}>();

const navItems: NavItem[] = [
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
    <PageFrame
        :breadcrumbs="breadcrumbs"
        title="Configurações"
        description="Gerencie seu perfil e as configurações da conta"
        body-class="max-w-4xl"
    >
        <nav
            class="flex shrink-0 gap-1 overflow-x-auto overflow-y-hidden border-b border-input"
            aria-label="Configurações"
        >
            <Link
                v-for="item in navItems"
                :key="toUrl(item.href)"
                :href="item.href"
                :aria-current="
                    isCurrentOrParentUrl(item.href) ? 'page' : undefined
                "
                class="-mb-px inline-flex min-h-11 shrink-0 items-center border-b-[3px] border-transparent px-4 text-[15px] font-[650] whitespace-nowrap text-muted-foreground transition-colors outline-none hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset aria-[current=page]:border-primary aria-[current=page]:text-action-text"
            >
                {{ item.title }}
            </Link>
        </nav>

        <div class="flex flex-col gap-6">
            <slot />
        </div>
    </PageFrame>
</template>
