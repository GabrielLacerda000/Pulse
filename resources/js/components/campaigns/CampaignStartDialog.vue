<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { Play } from '@lucide/vue';
import DisabledWithTooltip from '@/components/DisabledWithTooltip.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { start } from '@/routes/campaigns';
import type { Campaign } from '@/types';

defineProps<{
    campaign: Pick<Campaign, 'id' | 'name'>;
    blockedReason: string | null;
    labeled?: boolean;
    returnTo?: 'show';
}>();
</script>

<template>
    <DisabledWithTooltip v-if="blockedReason" :reason="blockedReason">
        <Button
            :variant="labeled ? 'default' : 'ghost'"
            :size="labeled ? 'sm' : 'icon-sm'"
            :class="{ 'rounded-full': labeled }"
            aria-label="Iniciar"
            disabled
        >
            <Play class="size-4" />
            <template v-if="labeled">Iniciar campanha</template>
        </Button>
    </DisabledWithTooltip>

    <Dialog v-else>
        <DialogTrigger as-child>
            <Button
                :variant="labeled ? 'default' : 'ghost'"
                :size="labeled ? 'sm' : 'icon-sm'"
                :class="['cursor-pointer', { 'rounded-full': labeled }]"
                title="Iniciar"
            >
                <Play class="size-4" />
                <template v-if="labeled">Iniciar campanha</template>
            </Button>
        </DialogTrigger>
        <DialogContent>
            <DialogHeader class="space-y-3">
                <DialogTitle>Iniciar campanha?</DialogTitle>
                <DialogDescription>
                    Iniciar
                    <span class="font-medium text-foreground">{{
                        campaign.name
                    }}</span
                    >? Isso vai começar o envio real das mensagens.
                </DialogDescription>
            </DialogHeader>

            <Form
                v-bind="start.form(campaign.id)"
                :options="{ preserveScroll: true }"
                v-slot="{ processing }"
            >
                <input
                    v-if="returnTo"
                    type="hidden"
                    name="return_to"
                    :value="returnTo"
                />
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button variant="secondary">Cancelar</Button>
                    </DialogClose>

                    <Button type="submit" :disabled="processing">
                        Iniciar
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
