<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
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
    <div class="flex flex-col space-y-6">
        <Heading
            variant="small"
            title="Envio automático"
            description="Os follow-ups saem sozinhos em dias úteis, no horário de Brasília. O que não couber no horário ou no limite fica em atraso."
        />

        <Form
            v-bind="update.form()"
            :options="{ preserveScroll: true }"
            class="space-y-6"
            v-slot="{ errors, processing }"
        >
            <div class="grid gap-2">
                <Label for="automatic_for_all" class="flex items-center gap-2">
                    <Checkbox
                        id="automatic_for_all"
                        name="automatic_for_all"
                        :default-value="automation.automatic_for_all"
                    />
                    Enviar automaticamente para todos os leads
                </Label>
                <p class="text-sm text-muted-foreground">
                    Desmarcado, só os leads ativados na própria página recebem
                    envio automático.
                </p>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div class="grid gap-2">
                    <Label for="start_time">Início</Label>
                    <Input
                        id="start_time"
                        name="start_time"
                        type="time"
                        required
                        :default-value="automation.start_time"
                    />
                    <InputError :message="errors.start_time" />
                </div>
                <div class="grid gap-2">
                    <Label for="end_time">Fim</Label>
                    <Input
                        id="end_time"
                        name="end_time"
                        type="time"
                        required
                        :default-value="automation.end_time"
                    />
                    <InputError :message="errors.end_time" />
                </div>
            </div>

            <div class="grid gap-2">
                <Label for="daily_limit">Limite diário de mensagens</Label>
                <Input
                    id="daily_limit"
                    name="daily_limit"
                    type="number"
                    min="1"
                    max="500"
                    required
                    class="w-24"
                    :default-value="automation.daily_limit"
                />
                <p class="text-sm text-muted-foreground">
                    Os follow-ups enviados por você no dia também contam.
                </p>
                <InputError :message="errors.daily_limit" />
            </div>

            <Button type="submit" :disabled="processing">Salvar</Button>
        </Form>
    </div>
</template>
