<script setup lang="ts">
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

/**
 * Confirmation modal. The confirm button repeats the action ("Excluir lead").
 * Open it with the `trigger` slot or `v-model:open`; handle `confirm` to run
 * the action and set `open` to false when done.
 */
withDefaults(
    defineProps<{
        title: string;
        description?: string;
        confirmLabel: string;
        cancelLabel?: string;
        processing?: boolean;
        destructive?: boolean;
        confirmTestId?: string;
    }>(),
    { cancelLabel: 'Cancelar', destructive: true },
);

const open = defineModel<boolean>('open', { default: false });
const emit = defineEmits<{ confirm: [] }>();
</script>

<template>
    <Dialog v-model:open="open">
        <DialogTrigger v-if="$slots.trigger" as-child>
            <slot name="trigger" />
        </DialogTrigger>
        <DialogContent>
            <DialogHeader class="space-y-3">
                <DialogTitle>{{ title }}</DialogTitle>
                <DialogDescription v-if="description || $slots.default">
                    <slot>{{ description }}</slot>
                </DialogDescription>
            </DialogHeader>

            <!-- Extra fields the action needs, e.g. a password. -->
            <slot name="body" />

            <DialogFooter class="gap-2">
                <DialogClose as-child>
                    <Button variant="secondary">{{ cancelLabel }}</Button>
                </DialogClose>
                <Button
                    :variant="destructive ? 'destructive' : 'default'"
                    :disabled="processing"
                    :data-test="confirmTestId"
                    @click="emit('confirm')"
                >
                    {{ confirmLabel }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
