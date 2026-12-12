<script setup lang="ts">
import { usePasskeyRegister } from '@laravel/passkeys/vue';
import { ref } from 'vue';
import FormField from '@/components/FormField.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { translatePasskeyError } from '@/lib/passkeyErrors';

const emit = defineEmits<{
    success: [];
}>();

const getDefaultPasskeyName = () => {
    const ua = navigator.userAgent;

    const browser = [
        { pattern: /Edg|Edge/, name: 'Edge' },
        { pattern: /OPR|Opera|OPiOS/, name: 'Opera' },
        { pattern: /Firefox|FxiOS/, name: 'Firefox' },
        { pattern: /Chrome|CriOS/, name: 'Chrome' },
        { pattern: /Safari/, name: 'Safari' },
    ].find(({ pattern }) => pattern.test(ua))?.name;

    const os = [
        { pattern: /iPhone/, name: 'iPhone' },
        { pattern: /iPad|Macintosh(?=.*Mobile)/, name: 'iPad' },
        { pattern: /Android/, name: 'Android' },
        { pattern: /Mac/, name: 'Mac' },
        { pattern: /Windows/, name: 'Windows' },
    ].find(({ pattern }) => pattern.test(ua))?.name;

    return [browser, os].filter(Boolean).join(' no ') || '';
};

const name = ref(getDefaultPasskeyName());
const showForm = ref(false);

const { register, isLoading, error, isSupported } = usePasskeyRegister({
    onSuccess: () => {
        name.value = '';
        showForm.value = false;
        emit('success');
    },
});

const handleSubmit = async (event: Event) => {
    event.preventDefault();

    if (!name.value.trim()) {
        return;
    }

    await register(name.value);
};

const handleCancel = () => {
    showForm.value = false;
    name.value = '';
};
</script>

<template>
    <div v-if="!isSupported" class="text-sm text-muted-foreground">
        Este navegador não oferece suporte a passkeys.
    </div>

    <Button
        v-else-if="!showForm"
        variant="outline"
        class="w-fit"
        @click="showForm = true"
    >
        Adicionar passkey
    </Button>

    <form
        v-else
        @submit="handleSubmit"
        class="flex flex-col gap-4 rounded-md border bg-secondary p-4"
    >
        <FormField
            v-slot="{ id, invalid, describedBy }"
            label="Nome da passkey"
            for="passkey-name"
            hint="Um nome ajuda a identificar esta passkey depois."
            :error="error ? translatePasskeyError(error) : undefined"
        >
            <Input
                :id="id"
                type="text"
                v-model="name"
                placeholder="Ex.: MacBook, iPhone"
                autofocus
                :aria-invalid="invalid"
                :aria-describedby="describedBy"
            />
        </FormField>

        <div class="flex flex-wrap gap-2">
            <Button type="submit" :disabled="isLoading || !name.trim()">
                {{ isLoading ? 'Registrando...' : 'Registrar passkey' }}
            </Button>
            <Button type="button" variant="ghost" @click="handleCancel">
                Cancelar
            </Button>
        </div>
    </form>
</template>
