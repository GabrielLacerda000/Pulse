import { router } from '@inertiajs/vue3';
import { useDebounceFn } from '@vueuse/core';
import { reactive, watch } from 'vue';
import { index } from '@/routes/leads';
import type { LeadFilters, LeadSortColumn } from '@/types';

export function toQueryParams(filters: LeadFilters): Record<string, string> {
    return Object.fromEntries(
        Object.entries(filters).filter(([, value]) => !!value),
    ) as Record<string, string>;
}

export function useLeadFilters(
    initialFilters: LeadFilters,
    options?: { url?: string; only?: string[] },
) {
    const url = options?.url ?? index.url();
    const only = options?.only ?? ['leads', 'filters'];

    // PHP sends no filters as `[]`, whose `sort` is the array method.
    const initial: LeadFilters = Array.isArray(initialFilters)
        ? {}
        : initialFilters;

    const filters = reactive<LeadFilters>({
        search: initial.search ?? '',
        status: initial.status ?? '',
        category: initial.category ?? '',
        city: initial.city ?? '',
        phone: initial.phone ?? '',
        sort: initial.sort ?? '',
        direction: initial.direction ?? '',
    });

    function applyFilters() {
        router.get(url, toQueryParams(filters), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            only,
        });
    }

    const applyFiltersDebounced = useDebounceFn(applyFilters, 300);

    watch([() => filters.search, () => filters.phone], () =>
        applyFiltersDebounced(),
    );

    watch(
        [() => filters.status, () => filters.category, () => filters.city],
        () => applyFilters(),
    );

    function toggleSort(column: LeadSortColumn) {
        if (filters.sort === column) {
            filters.direction = filters.direction === 'asc' ? 'desc' : 'asc';
        } else {
            filters.sort = column;
            filters.direction = 'asc';
        }

        applyFilters();
    }

    function goToPage(page: number) {
        router.get(
            url,
            { ...toQueryParams(filters), page },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                only,
            },
        );
    }

    return {
        filters,
        toggleSort,
        goToPage,
    };
}
