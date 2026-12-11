<script setup lang="ts">
import { Form, Link } from '@inertiajs/vue3';
import KeyValueRow from '@/components/KeyValueRow.vue';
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
    <section class="flex flex-col gap-3 rounded-lg border bg-card p-5">
        <div class="flex items-center justify-between gap-4">
            <h2 class="text-lg leading-6 font-[650] tracking-tight">
                Cadência
            </h2>
            <Link
                :href="editCadence()"
                class="text-sm font-semibold text-action-text underline-offset-4 hover:underline"
            >
                Editar etapas
            </Link>
        </div>

        <dl class="flex flex-col border-t pt-2">
            <KeyValueRow
                v-for="item in summary"
                :key="item.label"
                :label="item.label"
                :value="item.value"
            />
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
            <Button type="submit" variant="outline" :disabled="processing">
                Remover da cadência
            </Button>
        </Form>

        <Form
            v-else-if="cadence.can_add"
            v-bind="store.form(leadId)"
            :options="{ preserveScroll: true }"
            v-slot="{ processing }"
        >
            <Button type="submit" variant="outline" :disabled="processing">
                Adicionar à cadência
            </Button>
        </Form>
    </section>
</template>
