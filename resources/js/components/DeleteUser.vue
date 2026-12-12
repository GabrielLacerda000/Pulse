<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { TriangleAlert } from '@lucide/vue';
import { ref, useTemplateRef, watch } from 'vue';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import FormField from '@/components/FormField.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import SettingsCard from '@/components/SettingsCard.vue';
import { Button } from '@/components/ui/button';

const open = ref(false);
const passwordInput = useTemplateRef('passwordInput');
const form = useForm({ password: '' });

function destroy(): void {
    form.delete(ProfileController.destroy.url(), {
        preserveScroll: true,
        onSuccess: () => form.reset(),
        onError: () => passwordInput.value?.focus(),
    });
}

watch(open, (isOpen) => {
    if (!isOpen) {
        form.reset();
        form.clearErrors();
    }
});
</script>

<template>
    <SettingsCard
        title="Excluir conta"
        description="Exclua sua conta e todos os dados dela"
    >
        <p
            class="flex items-start gap-2 text-sm font-semibold text-destructive"
        >
            <TriangleAlert
                class="mt-px size-[18px] shrink-0"
                :stroke-width="1.75"
                aria-hidden="true"
            />
            Atenção: prossiga com cuidado, isso não pode ser desfeito.
        </p>

        <template #footer>
            <ConfirmDialog
                v-model:open="open"
                title="Tem certeza de que quer excluir sua conta?"
                description="Ao excluir a conta, todos os dados dela serão apagados de forma permanente. Digite sua senha para confirmar a exclusão."
                confirm-label="Excluir conta"
                confirm-test-id="confirm-delete-user-button"
                :processing="form.processing"
                @confirm="destroy"
            >
                <template #trigger>
                    <Button
                        variant="destructive"
                        data-test="delete-user-button"
                    >
                        Excluir conta
                    </Button>
                </template>
                <template #body>
                    <form @submit.prevent="destroy">
                        <FormField
                            v-slot="{ id, invalid, describedBy }"
                            label="Senha"
                            for="password"
                            :error="form.errors.password"
                        >
                            <PasswordInput
                                :id="id"
                                ref="passwordInput"
                                v-model="form.password"
                                name="password"
                                autocomplete="current-password"
                                placeholder="Senha"
                                :aria-invalid="invalid"
                                :aria-describedby="describedBy"
                            />
                        </FormField>
                    </form>
                </template>
            </ConfirmDialog>
        </template>
    </SettingsCard>
</template>
