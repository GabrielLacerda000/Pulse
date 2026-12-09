<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { Send } from '@lucide/vue';
import { ref } from 'vue';
import DisabledWithTooltip from '@/components/DisabledWithTooltip.vue';
import InputError from '@/components/InputError.vue';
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
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { store } from '@/routes/follow-ups/batches';
import type { DelaySeconds } from '@/types';

defineProps<{
    leadIds: number[];
    blockedReason: string | null;
    delaySeconds: DelaySeconds;
}>();

const open = ref(false);
</script>

<template>
    <DisabledWithTooltip v-if="blockedReason" :reason="blockedReason">
        <Button class="rounded-full" disabled>
            <Send class="size-4" />
            Enviar follow-ups
        </Button>
    </DisabledWithTooltip>

    <Dialog v-else v-model:open="open">
        <DialogTrigger as-child>
            <Button class="rounded-full" :disabled="leadIds.length === 0">
                <Send class="size-4" />
                Enviar follow-ups ({{ leadIds.length }})
            </Button>
        </DialogTrigger>
        <DialogContent>
            <DialogHeader class="space-y-3">
                <DialogTitle>Enviar follow-ups?</DialogTitle>
                <DialogDescription>
                    Mensagens selecionadas: {{ leadIds.length }}. Isso vai
                    começar o envio real, uma de cada vez.
                </DialogDescription>
            </DialogHeader>

            <Form
                v-bind="store.form()"
                :options="{ preserveScroll: true }"
                class="flex flex-col gap-4"
                v-slot="{ errors, processing }"
                @success="open = false"
            >
                <input
                    v-for="leadId in leadIds"
                    :key="leadId"
                    type="hidden"
                    name="lead_ids[]"
                    :value="leadId"
                />

                <div class="grid grid-cols-2 gap-4">
                    <div class="grid gap-2">
                        <Label for="delay_min_seconds">
                            Intervalo mínimo (segundos)
                        </Label>
                        <Input
                            id="delay_min_seconds"
                            name="delay_min_seconds"
                            type="number"
                            :min="delaySeconds.floor"
                            required
                            :default-value="delaySeconds.min"
                        />
                        <InputError :message="errors.delay_min_seconds" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="delay_max_seconds">
                            Intervalo máximo (segundos)
                        </Label>
                        <Input
                            id="delay_max_seconds"
                            name="delay_max_seconds"
                            type="number"
                            :min="delaySeconds.floor"
                            required
                            :default-value="delaySeconds.max"
                        />
                        <InputError :message="errors.delay_max_seconds" />
                    </div>
                </div>
                <InputError :message="errors.lead_ids" />

                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button variant="secondary">Cancelar</Button>
                    </DialogClose>
                    <Button type="submit" :disabled="processing">Enviar</Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
