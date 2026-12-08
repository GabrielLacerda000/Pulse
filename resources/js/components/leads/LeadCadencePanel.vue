<script setup lang="ts">
import { Form, Link } from '@inertiajs/vue3';
import LeadAutomaticFollowUp from '@/components/leads/LeadAutomaticFollowUp.vue';
import { Button } from '@/components/ui/button';
import { useCadenceSummary } from '@/composables/useCadenceSummary';
import { edit as editCadence } from '@/routes/cadence';
import { destroy, store } from '@/routes/leads/cadence';
import type { LeadCadence } from '@/types';

const props = defineProps<{
    leadId: number;
    cadence: LeadCadence;
}>();

const summary = useCadenceSummary(() => props.cadence);
</script>

<template>
    <div class="space-y-3 rounded-xl border border-border p-4">
        <div class="flex items-center justify-between gap-4">
            <h3 class="text-sm font-semibold text-muted-foreground uppercase">
                Cadência
            </h3>
            <Link
                :href="editCadence()"
                class="text-sm text-info hover:underline"
            >
                Editar etapas
            </Link>
        </div>

        <dl class="grid grid-cols-2 gap-y-2 text-sm">
            <template v-for="item in summary" :key="item.label">
                <dt class="text-muted-foreground">{{ item.label }}</dt>
                <dd class="text-foreground">{{ item.value }}</dd>
            </template>
        </dl>

        <LeadAutomaticFollowUp
            v-if="cadence.status === 'active'"
            :lead-id="leadId"
            :is-automatic="cadence.is_automatic"
            :automatic-for-all="cadence.automatic_for_all"
        />

        <Form
            v-if="cadence.status === 'active'"
            v-bind="destroy.form(leadId)"
            :options="{ preserveScroll: true }"
            v-slot="{ processing }"
        >
            <Button
                type="submit"
                variant="outline"
                class="rounded-full"
                :disabled="processing"
            >
                Remover da cadência
            </Button>
        </Form>

        <Form
            v-else-if="cadence.can_add"
            v-bind="store.form(leadId)"
            :options="{ preserveScroll: true }"
            v-slot="{ processing }"
        >
            <Button type="submit" class="rounded-full" :disabled="processing">
                Adicionar à cadência
            </Button>
        </Form>
    </div>
</template>
