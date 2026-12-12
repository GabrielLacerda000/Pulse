<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Plus, Trash2 } from '@lucide/vue';
import AutomaticFollowUpForm from '@/components/cadence/AutomaticFollowUpForm.vue';
import FormField from '@/components/FormField.vue';
import IconButton from '@/components/IconButton.vue';
import PageFrame from '@/components/PageFrame.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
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

const breadcrumbs = [
    { title: 'Dashboard', href: dashboard() },
    { title: 'Follow-ups', href: index() },
    { title: 'Cadência', href: edit() },
];

defineOptions({
    layout: { panels: true },
});

const { form, errors, canAddStep, addStep, removeStep, save } =
    useCadenceStepsForm(props.steps);

// Written here because braces inside the template would be read as bindings.
const variablesHint = 'Use {nome} e {cidade} para personalizar o texto.';
</script>

<template>
    <Head title="Cadência" />

    <PageFrame
        :breadcrumbs="breadcrumbs"
        title="Cadência"
        description="Os follow-ups enviados a um lead que ainda não respondeu. O dia 1 é o da primeira mensagem."
        body-class="max-w-6xl"
    >
        <div class="grid items-start gap-4 lg:grid-cols-[1.8fr_1fr]">
            <section class="flex flex-col gap-2 rounded-lg border bg-card p-5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-lg leading-6 font-[650] tracking-tight">
                        Etapas
                    </h2>
                    <p class="text-sm text-muted-foreground">
                        {{ variablesHint }}
                    </p>
                </div>

                <form class="flex flex-col" @submit.prevent="save">
                    <fieldset
                        v-for="(step, index) in form.steps"
                        :key="step.key"
                        class="flex flex-col gap-4 border-t py-4 sm:flex-row sm:items-start"
                    >
                        <FormField
                            v-slot="{ id, invalid, describedBy }"
                            label="Dia"
                            :for="`day-${step.key}`"
                            :error="errors[`steps.${index}.day`]"
                            class="sm:w-24"
                        >
                            <Input
                                :id="id"
                                v-model.number="step.day"
                                type="number"
                                min="2"
                                max="365"
                                required
                                :aria-invalid="invalid"
                                :aria-describedby="describedBy"
                            />
                        </FormField>

                        <FormField
                            v-slot="{ id, invalid, describedBy }"
                            label="Texto"
                            :for="`content-${step.key}`"
                            :error="errors[`steps.${index}.content`]"
                            class="min-w-0 flex-1"
                        >
                            <Textarea
                                :id="id"
                                v-model="step.content"
                                required
                                class="min-h-24"
                                :aria-invalid="invalid"
                                :aria-describedby="describedBy"
                            />
                        </FormField>

                        <IconButton
                            v-if="form.steps.length > 1"
                            label="Remover etapa"
                            class="self-end sm:mt-[26px] sm:self-start"
                            @click="removeStep(index)"
                        >
                            <Trash2 />
                        </IconButton>
                    </fieldset>

                    <p
                        v-if="errors.steps"
                        class="text-[13px] font-semibold text-destructive"
                    >
                        {{ errors.steps }}
                    </p>

                    <div
                        class="flex flex-wrap items-center justify-between gap-2 border-t pt-4"
                    >
                        <Button
                            v-if="canAddStep"
                            type="button"
                            variant="outline"
                            @click="addStep"
                        >
                            <Plus />
                            Nova etapa
                        </Button>
                        <span v-else />
                        <Button type="submit" :disabled="form.processing">
                            Salvar
                        </Button>
                    </div>
                </form>
            </section>

            <AutomaticFollowUpForm :automation="automation" />
        </div>
    </PageFrame>
</template>
