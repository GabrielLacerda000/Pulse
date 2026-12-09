<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { destroy, store } from '@/routes/leads/opt-out';

defineProps<{
    leadId: number;
    isOptedOut: boolean;
}>();
</script>

<template>
    <div class="space-y-3 rounded-xl border border-border p-4">
        <h3 class="text-sm font-semibold text-muted-foreground uppercase">
            Opt-out
        </h3>

        <p class="text-sm text-foreground">
            {{
                isOptedOut
                    ? 'Este número pediu para não receber mensagens: campanhas e follow-ups o ignoram.'
                    : 'Marque se o contato pediu para não receber mais mensagens. Ele será movido para perdido.'
            }}
        </p>

        <Form
            v-bind="isOptedOut ? destroy.form(leadId) : store.form(leadId)"
            :options="{ preserveScroll: true }"
            v-slot="{ processing }"
        >
            <Button
                type="submit"
                variant="outline"
                class="rounded-full"
                :disabled="processing"
            >
                {{ isOptedOut ? 'Desfazer opt-out' : 'Marcar opt-out' }}
            </Button>
        </Form>
    </div>
</template>
