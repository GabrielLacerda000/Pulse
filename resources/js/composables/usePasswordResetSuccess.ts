import { ref } from 'vue';

/**
 * Set when the reset form succeeds. The server answers by redirecting to the
 * login page, which reads this to show "Senha alterada" first.
 */
const wasPasswordReset = ref(false);

export function usePasswordResetSuccess() {
    return { wasPasswordReset };
}
