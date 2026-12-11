<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import FormField from '@/components/FormField.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { update } from '@/routes/cadence/automation';
import type { FollowUpAutomation } from '@/types';

defineProps<{
    automation: FollowUpAutomation;
}>();
</script>

<template>
    <section class="flex flex-col gap-3 rounded-lg border bg-card p-5">
        <div>
            <h2 class="text-lg leading-6 font-[650] tracking-tight">
                Envio automático
            </h2>
            <p class="text-sm text-muted-foreground">
                Os follow-ups saem sozinhos em dias úteis, no horário de
                Brasília. O que não couber no horário ou no limite fica em
                atraso.
            </p>
        </div>

        <Form
            v-bind="update.form()"
            :options="{ preserveScroll: true }"
            class="flex flex-col gap-4"
            v-slot="{ errors, processing }"
        >
            <div class="flex flex-col gap-1.5">
                <Label
                    for="automatic_for_all"
                    class="flex items-center gap-2 text-sm font-semibold"
                >
                    <Checkbox
                        id="automatic_for_all"
                        name="automatic_for_all"
                        :default-value="automation.automatic_for_all"
                    />
                    Enviar automaticamente para todos os leads
                </Label>
                <p class="text-[13px] font-medium text-muted-foreground">
                    Desmarcado, só os leads ativados na própria página recebem
                    envio automático.
                </p>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <FormField
                    v-slot="{ id, invalid, describedBy }"
                    label="Início"
                    for="start_time"
                    :error="errors.start_time"
                >
                    <Input
                        :id="id"
                        name="start_time"
                        type="time"
                        required
                        :default-value="automation.start_time"
                        :aria-invalid="invalid"
                        :aria-describedby="describedBy"
                    />
                </FormField>
                <FormField
                    v-slot="{ id, invalid, describedBy }"
                    label="Fim"
                    for="end_time"
                    :error="errors.end_time"
                >
                    <Input
                        :id="id"
                        name="end_time"
                        type="time"
                        required
                        :default-value="automation.end_time"
                        :aria-invalid="invalid"
                        :aria-describedby="describedBy"
                    />
                </FormField>
            </div>

            <FormField
                v-slot="{ id, invalid, describedBy }"
                label="Limite diário de mensagens"
                for="daily_limit"
                hint="Os follow-ups enviados por você no dia também contam."
                :error="errors.daily_limit"
            >
                <Input
                    :id="id"
                    name="daily_limit"
                    type="number"
                    min="1"
                    max="500"
                    required
                    class="w-28"
                    :default-value="automation.daily_limit"
                    :aria-invalid="invalid"
                    :aria-describedby="describedBy"
                />
            </FormField>

            <div>
                <Button type="submit" variant="outline" :disabled="processing">
                    Salvar envio automático
                </Button>
            </div>
        </Form>
    </section>
</template>
