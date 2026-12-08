import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import { update } from '@/routes/cadence';
import type { CadenceStep } from '@/types';

const MAX_STEPS = 10;
const DEFAULT_INTERVAL_DAYS = 5;

export function useCadenceStepsForm(steps: CadenceStep[]) {
    let nextKey = 0;

    const withKey = (step: CadenceStep) => ({ ...step, key: nextKey++ });

    const form = useForm({ steps: steps.map(withKey) });

    const canAddStep = computed(() => form.steps.length < MAX_STEPS);

    const errors = computed(() => form.errors as Record<string, string>);

    function addStep() {
        const lastDay = Math.max(1, ...form.steps.map((step) => step.day));

        form.steps.push(
            withKey({ day: lastDay + DEFAULT_INTERVAL_DAYS, content: '' }),
        );
    }

    function removeStep(index: number) {
        form.steps.splice(index, 1);
        form.clearErrors();
    }

    function save() {
        form.transform((data) => ({
            steps: data.steps.map(({ day, content }) => ({ day, content })),
        })).put(update.url(), {
            preserveScroll: true,
            // The server returns the steps ordered by day.
            preserveState: 'errors',
        });
    }

    return { form, errors, canAddStep, addStep, removeStep, save };
}
