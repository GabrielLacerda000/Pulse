<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { update } from '@/routes/leads/cadence/automatic';

defineProps<{
    leadId: number;
    isAutomatic: boolean;
    automaticForAll: boolean;
}>();
</script>

<template>
    <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
        <p class="text-muted-foreground">
            <template v-if="automaticForAll">
                Envio automático ativo para todos os leads.
            </template>
            <template v-else-if="isAutomatic">
                Envio automático ativo para este lead.
            </template>
            <template v-else>Os follow-ups esperam o seu envio.</template>
        </p>

        <Form
            v-if="!automaticForAll"
            v-bind="update.form(leadId)"
            :options="{ preserveScroll: true }"
            v-slot="{ processing }"
        >
            <input
                type="hidden"
                name="is_automatic"
                :value="isAutomatic ? 0 : 1"
            />
            <Button
                type="submit"
                variant="secondary"
                size="sm"
                class="rounded-full"
                :disabled="processing"
            >
                {{ isAutomatic ? 'Desativar' : 'Ativar envio automático' }}
            </Button>
        </Form>
    </div>
</template>
