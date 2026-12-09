<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Plus, Trash2 } from '@lucide/vue';
import AutomaticFollowUpForm from '@/components/cadence/AutomaticFollowUpForm.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useCadenceStepsForm } from '@/composables/useCadenceStepsForm';
import { dashboard } from '@/routes';
import { edit } from '@/routes/cadence';
import { index } from '@/routes/follow-ups';
import type { CadenceStep, FollowUpAutomation } from '@/types';

const props = defineProps<{
    steps: CadenceStep[];
    automation: FollowUpAutomation;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Follow-ups', href: index() },
            { title: 'Cadência', href: edit() },
        ],
    },
});

const { form, errors, canAddStep, addStep, removeStep, save } =
    useCadenceStepsForm(props.steps);

// Written here because braces inside the template would be read as bindings.
const variablesHint = 'Use {nome} e {cidade} para personalizar o texto.';
</script>

<template>
    <Head title="Cadência" />

    <div class="mx-auto flex w-full max-w-xl flex-col gap-12 p-6">
        <div class="flex flex-col space-y-6">
            <Heading
                title="Cadência"
                description="Os follow-ups enviados a um lead que ainda não respondeu. O dia 1 é o da primeira mensagem."
            />

            <p class="text-sm text-muted-foreground">{{ variablesHint }}</p>

            <form class="space-y-6" @submit.prevent="save">
                <fieldset
                    v-for="(step, index) in form.steps"
                    :key="step.key"
                    class="grid gap-3 rounded-xl border border-border p-4"
                >
                    <div class="flex items-end justify-between gap-3">
                        <div class="grid gap-2">
                            <Label :for="`day-${step.key}`">Dia</Label>
                            <Input
                                :id="`day-${step.key}`"
                                v-model.number="step.day"
                                type="number"
                                min="2"
                                max="365"
                                required
                                class="w-24"
                            />
                        </div>

                        <Button
                            v-if="form.steps.length > 1"
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            title="Remover etapa"
                            @click="removeStep(index)"
                        >
                            <Trash2 class="size-4" />
                        </Button>
                    </div>
                    <InputError :message="errors[`steps.${index}.day`]" />

                    <div class="grid gap-2">
                        <Label :for="`content-${step.key}`">Texto</Label>
                        <Textarea
                            :id="`content-${step.key}`"
                            v-model="step.content"
                            required
                            class="min-h-24"
                        />
                        <InputError
                            :message="errors[`steps.${index}.content`]"
                        />
                    </div>
                </fieldset>

                <InputError :message="errors.steps" />

                <div class="flex flex-wrap gap-2">
                    <Button type="submit" :disabled="form.processing">
                        Salvar
                    </Button>
                    <Button
                        v-if="canAddStep"
                        type="button"
                        variant="secondary"
                        @click="addStep"
                    >
                        <Plus class="size-4" />
                        Nova etapa
                    </Button>
                </div>
            </form>
        </div>

        <AutomaticFollowUpForm :automation="automation" />
    </div>
</template>
