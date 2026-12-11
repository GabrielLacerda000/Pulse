<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Play } from '@lucide/vue';
import { ref } from 'vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import DisabledWithTooltip from '@/components/DisabledWithTooltip.vue';
import IconButton from '@/components/IconButton.vue';
import { Button } from '@/components/ui/button';
import { start } from '@/routes/campaigns';
import type { Campaign } from '@/types';

const props = defineProps<{
    campaign: Pick<Campaign, 'id' | 'name'>;
    blockedReason: string | null;
    labeled?: boolean;
    returnTo?: 'show';
}>();

const open = ref(false);
const processing = ref(false);

function startCampaign() {
    router.post(
        start.url(props.campaign.id),
        props.returnTo ? { return_to: props.returnTo } : {},
        {
            preserveScroll: true,
            onStart: () => (processing.value = true),
            onFinish: () => (processing.value = false),
            onSuccess: () => (open.value = false),
        },
    );
}
</script>

<template>
    <DisabledWithTooltip v-if="blockedReason" :reason="blockedReason">
        <Button v-if="labeled" aria-label="Iniciar" disabled>
            <Play class="size-4" />
            Iniciar campanha
        </Button>
        <Button
            v-else
            variant="ghost"
            size="icon-lg"
            aria-label="Iniciar"
            disabled
        >
            <Play class="size-5" />
        </Button>
    </DisabledWithTooltip>

    <ConfirmDialog
        v-else
        v-model:open="open"
        title="Iniciar campanha?"
        confirm-label="Iniciar campanha"
        :destructive="false"
        :processing="processing"
        @confirm="startCampaign"
    >
        <template #trigger>
            <Button v-if="labeled">
                <Play class="size-4" />
                Iniciar campanha
            </Button>
            <IconButton v-else label="Iniciar">
                <Play class="size-5" />
            </IconButton>
        </template>
        Iniciar
        <span class="font-medium text-foreground">{{ campaign.name }}</span
        >? Isso vai começar o envio real das mensagens.
    </ConfirmDialog>
</template>
