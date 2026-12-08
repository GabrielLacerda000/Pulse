<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { TriangleAlert } from '@lucide/vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { destroy } from '@/routes/conversations/attention';
import type { AttentionRequest } from '@/types';

defineProps<{
    conversationId: number;
    attentionRequest: AttentionRequest;
}>();
</script>

<template>
    <Alert>
        <TriangleAlert />
        <AlertTitle>Precisa de você</AlertTitle>
        <AlertDescription>
            <p>{{ attentionRequest.reason }}</p>
            <Form
                v-bind="destroy.form(conversationId)"
                :options="{ preserveScroll: true }"
                v-slot="{ processing }"
            >
                <Button
                    type="submit"
                    size="sm"
                    variant="outline"
                    :disabled="processing"
                >
                    Marcar como resolvida
                </Button>
            </Form>
        </AlertDescription>
    </Alert>
</template>
