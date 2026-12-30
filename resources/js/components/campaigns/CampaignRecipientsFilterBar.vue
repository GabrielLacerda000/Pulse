<script setup lang="ts">
import { Search, X } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { CAMPAIGN_RECIPIENT_STATUS_LABELS } from '@/constants/campaignRecipientStatus';
import type { CampaignRecipientFilters } from '@/types';

const search = defineModel<CampaignRecipientFilters['search']>('search', {
    default: '',
});
const status = defineModel<CampaignRecipientFilters['status']>('status', {
    default: '',
});

const ALL_VALUE = 'all';
const STATUS_OPTIONS: Exclude<
    NonNullable<CampaignRecipientFilters['status']>,
    ''
>[] = ['pending', 'sent', 'failed', 'unconfirmed', 'skipped'];

const hasActiveFilters = computed(() => !!(search.value || status.value));

function clearFilters() {
    search.value = '';
    status.value = '';
}
</script>

<template>
    <div class="grid items-center gap-3 sm:grid-cols-2 lg:grid-cols-3">
        <div class="relative">
            <Search
                class="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
            />
            <Input
                v-model="search"
                type="search"
                placeholder="Buscar por nome ou telefone..."
                class="pl-9"
            />
        </div>

        <Select
            :model-value="status || ALL_VALUE"
            @update:model-value="
                (value) =>
                    (status =
                        value === ALL_VALUE
                            ? ''
                            : (value as CampaignRecipientFilters['status']))
            "
        >
            <SelectTrigger class="w-full min-w-0">
                <SelectValue placeholder="Status" />
            </SelectTrigger>
            <SelectContent>
                <SelectItem :value="ALL_VALUE">Todos os status</SelectItem>
                <SelectItem
                    v-for="statusOption in STATUS_OPTIONS"
                    :key="statusOption"
                    :value="statusOption"
                >
                    {{ CAMPAIGN_RECIPIENT_STATUS_LABELS[statusOption] }}
                </SelectItem>
            </SelectContent>
        </Select>

        <Button
            v-if="hasActiveFilters"
            variant="ghost"
            size="sm"
            class="justify-self-start text-muted-foreground"
            @click="clearFilters"
        >
            <X class="size-4" />
            Limpar filtros
        </Button>
    </div>
</template>
