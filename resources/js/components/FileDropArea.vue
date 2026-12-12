<script setup lang="ts">
import { FileSpreadsheet, Upload } from '@lucide/vue';
import { ref, useTemplateRef } from 'vue';
import { buttonVariants } from '@/components/ui/button';

/**
 * Dashed area around a single native file input: click it, or drop a file on
 * it. The input stays in the surrounding form, so the file is submitted like
 * any other field. Wrap it in a `FormField` for the label and error.
 */
defineProps<{
    id: string;
    name: string;
    accept?: string;
    hint?: string;
    invalid?: boolean;
    describedBy?: string;
}>();

const emit = defineEmits<{
    select: [file: File | null];
}>();

const input = useTemplateRef<HTMLInputElement>('input');
const fileName = ref('');
const isDragging = ref(false);

function syncSelection(): void {
    const file = input.value?.files?.[0] ?? null;

    fileName.value = file?.name ?? '';
    emit('select', file);
}

function onDragLeave(event: DragEvent): void {
    const area = event.currentTarget as HTMLElement;

    if (!area.contains(event.relatedTarget as Node | null)) {
        isDragging.value = false;
    }
}

function onDrop(event: DragEvent): void {
    isDragging.value = false;

    const file = event.dataTransfer?.files[0];

    if (!file || !input.value) {
        return;
    }

    const transfer = new DataTransfer();
    transfer.items.add(file);
    input.value.files = transfer.files;
    syncSelection();
}
</script>

<template>
    <div
        :class="[
            'flex cursor-pointer flex-col items-center gap-2.5 rounded-lg border-2 border-dashed px-6 py-9 text-center transition-colors focus-within:ring-[3px] focus-within:ring-ring/50',
            invalid ? 'border-destructive' : 'border-input',
            isDragging && 'border-primary bg-muted',
        ]"
        @click="input?.click()"
        @dragover.prevent="isDragging = true"
        @dragleave="onDragLeave"
        @drop.prevent="onDrop"
    >
        <input
            :id="id"
            ref="input"
            type="file"
            :name="name"
            :accept="accept"
            :aria-invalid="invalid"
            :aria-describedby="describedBy"
            class="sr-only"
            @click.stop
            @change="syncSelection"
        />
        <component
            :is="fileName ? FileSpreadsheet : Upload"
            class="size-5 text-muted-foreground"
            :stroke-width="1.75"
            aria-hidden="true"
        />
        <p class="max-w-full font-semibold break-all" aria-live="polite">
            {{ fileName || 'Arraste o arquivo para cá' }}
        </p>
        <p v-if="hint" class="text-sm text-muted-foreground">{{ hint }}</p>
        <span
            aria-hidden="true"
            :class="buttonVariants({ variant: 'outline' })"
        >
            {{ fileName ? 'Trocar arquivo' : 'Escolher arquivo' }}
        </span>
    </div>
</template>
