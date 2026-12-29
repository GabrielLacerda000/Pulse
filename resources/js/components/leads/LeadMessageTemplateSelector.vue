<script setup lang="ts">
import { Link, useHttp } from '@inertiajs/vue3';
import { ChevronDown, MessageCircle } from '@lucide/vue';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Spinner } from '@/components/ui/spinner';
import { buildWhatsAppUrl } from '@/lib/whatsapp';
import { index as leadMessageTemplates } from '@/routes/leads/message-templates';
import { create as createMessageTemplate } from '@/routes/message-templates';
import type { RenderedMessageTemplate } from '@/types';

const props = withDefaults(
    defineProps<{
        whatsappPhone: string | null;
        /** Templates already sent with the page. */
        messageTemplates?: RenderedMessageTemplate[];
        /** Without them, this Lead's templates are loaded when the menu opens. */
        leadId?: number;
        iconOnly?: boolean;
    }>(),
    {
        messageTemplates: undefined,
        leadId: undefined,
        iconOnly: false,
    },
);

const http = useHttp();
const loadedTemplates = ref<RenderedMessageTemplate[] | null>(null);
const loadFailed = ref(false);

const templates = computed(
    () => props.messageTemplates ?? loadedTemplates.value,
);

async function loadTemplates(): Promise<void> {
    if (
        props.messageTemplates !== undefined ||
        props.leadId === undefined ||
        http.processing
    ) {
        return;
    }

    loadFailed.value = false;
    loadedTemplates.value = null;

    try {
        const response = (await http.submit(
            leadMessageTemplates(props.leadId),
        )) as { messageTemplates: RenderedMessageTemplate[] };

        loadedTemplates.value = response.messageTemplates;
    } catch {
        loadFailed.value = true;
    }
}

function handleOpenChange(open: boolean): void {
    if (open) {
        void loadTemplates();
    }
}

const templateUrls = computed(() => {
    const phone = props.whatsappPhone;

    if (!phone || !templates.value) {
        return [];
    }

    return templates.value.map((template) => ({
        ...template,
        whatsappUrl: buildWhatsAppUrl(phone, template.renderedContent),
    }));
});
</script>

<template>
    <div
        v-if="messageTemplates?.length === 0"
        :class="[
            'flex items-center gap-2 text-sm text-muted-foreground',
            iconOnly && 'whitespace-nowrap',
        ]"
    >
        <span v-if="!iconOnly">Nenhum modelo de mensagem cadastrado.</span>
        <Link
            :href="createMessageTemplate()"
            class="text-primary underline-offset-4 hover:underline"
            :title="
                iconOnly
                    ? 'Nenhum modelo de mensagem cadastrado. Criar modelo'
                    : undefined
            "
        >
            Criar modelo
        </Link>
    </div>

    <DropdownMenu v-else @update:open="handleOpenChange">
        <DropdownMenuTrigger as-child>
            <Button
                :variant="iconOnly ? 'ghost' : 'outline'"
                :size="iconOnly ? 'icon-lg' : undefined"
                :class="
                    iconOnly
                        ? 'text-success hover:bg-success-soft hover:text-success'
                        : 'rounded-full bg-success text-white hover:bg-success/90'
                "
                :disabled="!whatsappPhone"
                :title="
                    whatsappPhone
                        ? 'Abrir WhatsApp'
                        : 'Sem telefone válido para WhatsApp'
                "
                :aria-label="
                    whatsappPhone
                        ? 'Abrir WhatsApp'
                        : 'Sem telefone válido para WhatsApp'
                "
            >
                <MessageCircle :class="iconOnly ? 'size-5' : 'size-4'" />
                <template v-if="!iconOnly">
                    Abrir WhatsApp
                    <ChevronDown class="size-4" />
                </template>
            </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end">
            <div
                v-if="loadFailed"
                class="px-2 py-1.5 text-sm text-destructive"
                role="alert"
            >
                Não foi possível carregar os modelos.
            </div>
            <DropdownMenuItem v-if="loadFailed" @select.prevent="loadTemplates">
                Tentar novamente
            </DropdownMenuItem>
            <div
                v-else-if="!templates"
                class="flex items-center gap-2 px-2 py-1.5 text-sm text-muted-foreground"
            >
                <Spinner />
                Carregando modelos…
            </div>
            <template v-else-if="templates.length === 0">
                <div class="px-2 py-1.5 text-sm text-muted-foreground">
                    Nenhum modelo de mensagem cadastrado.
                </div>
                <DropdownMenuItem as-child>
                    <Link
                        :href="createMessageTemplate()"
                        class="block w-full cursor-pointer"
                    >
                        Criar modelo
                    </Link>
                </DropdownMenuItem>
            </template>
            <DropdownMenuItem
                v-for="template in templateUrls"
                :key="template.id"
                as-child
            >
                <a
                    :href="template.whatsappUrl"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="block w-full cursor-pointer"
                >
                    {{ template.name }}
                </a>
            </DropdownMenuItem>
        </DropdownMenuContent>
    </DropdownMenu>
</template>
