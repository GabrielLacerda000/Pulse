<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    Bot,
    CalendarClock,
    Kanban,
    LayoutGrid,
    Megaphone,
    MessageCircle,
    MessageSquareText,
    MessagesSquare,
    Users,
} from '@lucide/vue';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavFooter from '@/components/NavFooter.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import { edit as agentEdit } from '@/routes/agent';
import { index as campaignsIndex } from '@/routes/campaigns';
import { index as conversationsIndex } from '@/routes/conversations';
import { index as followUpsIndex } from '@/routes/follow-ups';
import { index as leadsIndex } from '@/routes/leads';
import { index as messageTemplatesIndex } from '@/routes/message-templates';
import { index as pipelineIndex } from '@/routes/pipeline';
import { show as whatsappShow } from '@/routes/whatsapp';
import type { NavItem } from '@/types';

const page = usePage();

const navGroups = computed<{ title: string; items: NavItem[] }[]>(() => [
    {
        title: 'Atendimento',
        items: [
            {
                title: 'Dashboard',
                href: dashboard(),
                icon: LayoutGrid,
            },
            {
                title: 'Conversas',
                href: conversationsIndex(),
                icon: MessagesSquare,
                badge: page.props.attentionCount,
            },
            {
                title: 'Follow-ups',
                href: followUpsIndex(),
                icon: CalendarClock,
            },
        ],
    },
    {
        title: 'Vendas',
        items: [
            {
                title: 'Leads',
                href: leadsIndex(),
                icon: Users,
            },
            {
                title: 'Pipeline',
                href: pipelineIndex(),
                icon: Kanban,
            },
            {
                title: 'Campanhas',
                href: campaignsIndex(),
                icon: Megaphone,
            },
        ],
    },
    {
        title: 'Automação',
        items: [
            {
                title: 'Agente',
                href: agentEdit(),
                icon: Bot,
            },
            {
                title: 'Modelos de mensagem',
                href: messageTemplatesIndex(),
                icon: MessageSquareText,
            },
        ],
    },
    ...(page.props.ownsWhatsAppConnection
        ? [
              {
                  title: 'Canais',
                  items: [
                      {
                          title: 'WhatsApp',
                          href: whatsappShow(),
                          icon: MessageCircle,
                      },
                  ],
              },
          ]
        : []),
]);

const footerNavItems: NavItem[] = [
    // {
    //     title: 'Repository',
    //     href: 'https://github.com/laravel/vue-starter-kit',
    //     icon: FolderGit2,
    // },
    // {
    //     title: 'Documentation',
    //     href: 'https://laravel.com/docs/starter-kits#vue',
    //     icon: BookOpen,
    // },
];
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="dashboard()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain
                v-for="group in navGroups"
                :key="group.title"
                :title="group.title"
                :items="group.items"
            />
        </SidebarContent>

        <SidebarFooter>
            <NavFooter :items="footerNavItems" />
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
