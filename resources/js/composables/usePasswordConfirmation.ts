import { useHttp } from '@inertiajs/vue3';
import type { Ref } from 'vue';
import { ref } from 'vue';
import { confirmation } from '@/routes/password';

export type UsePasswordConfirmationReturn = {
    isDialogOpen: Ref<boolean>;
    withConfirmedPassword: (action: () => void) => Promise<void>;
    handleConfirmed: () => void;
};

/**
 * Guard a sensitive action behind Fortify's password confirmation: runs the
 * action straight away if the password was confirmed recently, otherwise
 * opens ConfirmPasswordDialog and runs it once the user confirms. The
 * matching endpoint is also protected server-side by RequirePassword.
 */
export const usePasswordConfirmation = (): UsePasswordConfirmationReturn => {
    const isDialogOpen = ref(false);
    const statusRequest = useHttp();
    let pendingAction: (() => void) | null = null;

    const withConfirmedPassword = async (action: () => void): Promise<void> => {
        const { confirmed } = (await statusRequest.submit(confirmation())) as {
            confirmed: boolean;
        };

        if (confirmed) {
            action();

            return;
        }

        pendingAction = action;
        isDialogOpen.value = true;
    };

    const handleConfirmed = (): void => {
        isDialogOpen.value = false;
        pendingAction?.();
        pendingAction = null;
    };

    return { isDialogOpen, withConfirmedPassword, handleConfirmed };
};
