<script setup lang="ts">
import { Search, Users } from '@lucide/vue';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useContentEnter } from '@/composables/useContentEnter';
import { usePhoneMask } from '@/composables/usePhoneMask';
import { LEAD_STATUS_LABELS } from '@/constants/leadStatus';
import type { Lead, LeadFilterOptions } from '@/types';

/**
 * Who receives the campaign: stage, category and city narrow the contact
 * list, and the summary box counts who was picked.
 */
const props = defineProps<{
    leads: Lead[];
    filterOptions: LeadFilterOptions;
    /** Contacts left out for lacking a phone or having opted out. */
    excludedCount: number;
    error?: string;
}>();

const selected = defineModel<number[]>({ default: () => [] });

const { formatPhoneDisplay, stripPhoneDigits } = usePhoneMask();

const ALL_VALUE = 'all';

const search = ref('');
const filters = ref({ status: '', category: '', city: '' });

const selects = computed(() => [
    {
        key: 'status' as const,
        label: 'Etapa',
        options: props.filterOptions.statuses.map((status) => ({
            value: status,
            label: LEAD_STATUS_LABELS[status],
        })),
    },
    {
        key: 'category' as const,
        label: 'Categoria',
        options: props.filterOptions.categories.map((category) => ({
            value: category,
            label: category,
        })),
    },
    {
        key: 'city' as const,
        label: 'Cidade',
        options: props.filterOptions.cities.map((city) => ({
            value: city,
            label: city,
        })),
    },
]);

function matchesSearch(lead: Lead): boolean {
    const term = search.value.trim().toLowerCase();

    if (!term) {
        return true;
    }

    const digits = stripPhoneDigits(term);

    return (
        lead.company_name.toLowerCase().includes(term) ||
        (digits !== '' && stripPhoneDigits(lead.phone).includes(digits))
    );
}

// The search is left out: replaying on every keystroke would flicker.
const { contentKey, contentClass } = useContentEnter(() =>
    Object.values(filters.value).join('|'),
);

const filteredLeads = computed(() =>
    props.leads.filter(
        (lead) =>
            (!filters.value.status || lead.status === filters.value.status) &&
            (!filters.value.category ||
                lead.category === filters.value.category) &&
            (!filters.value.city || lead.city === filters.value.city) &&
            matchesSearch(lead),
    ),
);

const allSelected = computed(
    () =>
        filteredLeads.value.length > 0 &&
        filteredLeads.value.every((lead) => selected.value.includes(lead.id)),
);

function toggle(leadId: number, checked: boolean) {
    selected.value = checked
        ? [...selected.value, leadId]
        : selected.value.filter((id) => id !== leadId);
}

function toggleAll() {
    const ids = filteredLeads.value.map((lead) => lead.id);
    const others = selected.value.filter((id) => !ids.includes(id));

    selected.value = allSelected.value ? others : [...others, ...ids];
}

const linkClass =
    'min-h-11 text-sm font-semibold text-action-text underline-offset-4 hover:underline';
</script>

<template>
    <div class="grid gap-3.5">
        <div class="grid gap-4 sm:grid-cols-3">
            <div
                v-for="select in selects"
                :key="select.key"
                class="grid min-w-0 gap-2"
            >
                <Label :for="`audience-${select.key}`">{{
                    select.label
                }}</Label>
                <Select
                    :model-value="filters[select.key] || ALL_VALUE"
                    @update:model-value="
                        (value) =>
                            (filters[select.key] =
                                value === ALL_VALUE ? '' : String(value))
                    "
                >
                    <SelectTrigger
                        :id="`audience-${select.key}`"
                        class="w-full"
                    >
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem :value="ALL_VALUE">Todas</SelectItem>
                        <SelectItem
                            v-for="option in select.options"
                            :key="option.value"
                            :value="option.value"
                        >
                            {{ option.label }}
                        </SelectItem>
                    </SelectContent>
                </Select>
            </div>
        </div>

        <div class="relative">
            <Search
                class="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
            />
            <Input
                v-model="search"
                type="search"
                placeholder="Buscar por empresa ou telefone"
                aria-label="Buscar contato"
                class="pl-9"
                @keydown.enter.prevent
            />
        </div>

        <div class="overflow-hidden rounded-lg border bg-card">
            <div
                class="flex items-center justify-between gap-3 border-b bg-secondary px-3"
            >
                <span class="text-[13px] font-semibold text-muted-foreground">
                    {{ filteredLeads.length }}
                    {{ filteredLeads.length === 1 ? 'contato' : 'contatos' }}
                    na lista
                </span>
                <button
                    type="button"
                    :class="linkClass"
                    :disabled="filteredLeads.length === 0"
                    @click="toggleAll"
                >
                    {{ allSelected ? 'Desmarcar todos' : 'Selecionar todos' }}
                </button>
            </div>
            <div
                :key="contentKey"
                class="max-h-64 overflow-y-auto"
                :class="contentClass"
            >
                <p
                    v-if="filteredLeads.length === 0"
                    class="px-3 py-4 text-sm text-muted-foreground"
                >
                    Nenhum lead com telefone válido para WhatsApp foi
                    encontrado.
                </p>
                <label
                    v-for="lead in filteredLeads"
                    :key="lead.id"
                    class="flex min-h-11 cursor-pointer items-center gap-3 border-b border-border/60 px-3 py-2.5 text-sm last:border-b-0 hover:bg-secondary"
                >
                    <Checkbox
                        :model-value="selected.includes(lead.id)"
                        @update:model-value="
                            (checked) => toggle(lead.id, checked === true)
                        "
                    />
                    <span class="font-medium">{{ lead.company_name }}</span>
                    <span class="text-muted-foreground">{{
                        formatPhoneDisplay(lead.whatsapp_phone)
                    }}</span>
                </label>
            </div>
        </div>

        <div
            class="flex items-center gap-3.5 rounded-lg border border-primary bg-accent px-4 py-3.5"
        >
            <Users class="size-5 shrink-0 text-action-text" />
            <div class="min-w-0 flex-1" aria-live="polite">
                <p class="font-semibold">
                    {{ selected.length }}
                    {{
                        selected.length === 1
                            ? 'contato vai receber'
                            : 'contatos vão receber'
                    }}
                </p>
                <p v-if="excludedCount > 0" class="text-sm">
                    {{
                        excludedCount === 1
                            ? '1 fica de fora por não ter telefone ou ter pedido para parar.'
                            : `${excludedCount} ficam de fora por não terem telefone ou terem pedido para parar.`
                    }}
                </p>
            </div>
            <button
                v-if="selected.length > 0"
                type="button"
                :class="linkClass"
                @click="selected = []"
            >
                Limpar seleção
            </button>
        </div>

        <input
            v-for="leadId in selected"
            :key="leadId"
            type="hidden"
            name="lead_ids[]"
            :value="leadId"
        />
        <InputError :message="error" />
    </div>
</template>
