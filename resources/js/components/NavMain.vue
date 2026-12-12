<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronRight } from '@lucide/vue';
import { useStorage } from '@vueuse/core';
import { computed } from 'vue';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuBadge,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import type { NavItem } from '@/types';

const props = defineProps<{
    title: string;
    items: NavItem[];
}>();

const { isCurrentUrl } = useCurrentUrl();
const { state } = useSidebar();

const isOpen = useStorage(`nav-group:${props.title}`, true);

/** In icon mode the titles are hidden, so the items must always show. */
const isExpanded = computed(() => isOpen.value || state.value === 'collapsed');
</script>

<template>
    <Collapsible :open="isExpanded" as-child @update:open="isOpen = $event">
        <SidebarGroup class="px-2 py-1">
            <SidebarGroupLabel as-child>
                <CollapsibleTrigger
                    class="cursor-pointer justify-between hover:text-sidebar-foreground"
                >
                    {{ title }}
                    <ChevronRight
                        class="transition-transform duration-200"
                        :class="{ 'rotate-90': isExpanded }"
                    />
                </CollapsibleTrigger>
            </SidebarGroupLabel>
            <CollapsibleContent>
                <SidebarMenu>
                    <SidebarMenuItem v-for="item in items" :key="item.title">
                        <SidebarMenuButton
                            as-child
                            class="text-muted-foreground hover:bg-foreground/5 hover:text-foreground active:bg-foreground/10 active:text-foreground data-[active=true]:bg-foreground/10 data-[active=true]:text-foreground data-[active=true]:shadow-none"
                            :is-active="isCurrentUrl(item.href)"
                            :tooltip="item.title"
                        >
                            <Link :href="item.href">
                                <component :is="item.icon" />
                                <span>{{ item.title }}</span>
                            </Link>
                        </SidebarMenuButton>
                        <SidebarMenuBadge
                            v-if="item.badge"
                            class="right-2 min-w-[22px] rounded-full bg-primary font-bold text-primary-foreground peer-hover/menu-button:text-primary-foreground peer-data-[active=true]/menu-button:text-primary-foreground"
                        >
                            {{ item.badge }}
                        </SidebarMenuBadge>
                    </SidebarMenuItem>
                </SidebarMenu>
            </CollapsibleContent>
        </SidebarGroup>
    </Collapsible>
</template>
