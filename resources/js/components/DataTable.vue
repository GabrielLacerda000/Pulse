<script setup lang="ts" generic="Row extends Record<string, any>">
import type { HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';

export type DataTableColumn = {
    key: string;
    label: string;
    /** Classes for both the header and body cells of this column. */
    class?: HTMLAttributes['class'];
    /** Hides the label visually (e.g. the actions column). */
    srOnlyLabel?: boolean;
};

/**
 * Table with a sunken header and 60px rows. Cells render `row[key]` unless a
 * `cell-<key>` slot is given (receives `{ row }`); a header can be replaced
 * with a `head-<key>` slot (e.g. sortable headers). Use `empty` for the empty
 * state. Wrap row actions in `IconButton`s. Use `footer` for a bar closing the
 * table card (e.g. row count and pagination).
 */
const props = defineProps<{
    columns: DataTableColumn[];
    rows: Row[];
    rowKey?: keyof Row & string;
    /** Accessible table name. */
    caption?: string;
    rowClass?: (row: Row) => HTMLAttributes['class'];
}>();

function keyOf(row: Row, index: number): string | number {
    return props.rowKey ? row[props.rowKey] : index;
}
</script>

<template>
    <div class="overflow-hidden rounded-lg border bg-card">
        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-sm">
                <caption v-if="caption" class="sr-only">
                    {{
                        caption
                    }}
                </caption>
                <thead>
                    <tr>
                        <th
                            v-for="column in columns"
                            :key="column.key"
                            scope="col"
                            :class="
                                cn(
                                    'h-11 bg-secondary px-3 text-left text-[13px] font-semibold whitespace-nowrap text-muted-foreground',
                                    column.class,
                                )
                            "
                        >
                            <slot :name="`head-${column.key}`" :column="column">
                                <span
                                    :class="{ 'sr-only': column.srOnlyLabel }"
                                    >{{ column.label }}</span
                                >
                            </slot>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="(row, index) in rows"
                        :key="keyOf(row, index)"
                        :class="
                            cn(
                                'h-[60px] border-t',
                                rowClass ? rowClass(row) : undefined,
                            )
                        "
                    >
                        <td
                            v-for="column in columns"
                            :key="column.key"
                            :class="cn('px-3 py-2', column.class)"
                        >
                            <slot :name="`cell-${column.key}`" :row="row">
                                {{ row[column.key] }}
                            </slot>
                        </td>
                    </tr>
                    <tr v-if="rows.length === 0 && $slots.empty">
                        <td :colspan="columns.length" class="px-3 py-10">
                            <slot name="empty" />
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <div v-if="$slots.footer" class="border-t px-5 py-2">
            <slot name="footer" />
        </div>
    </div>
</template>
