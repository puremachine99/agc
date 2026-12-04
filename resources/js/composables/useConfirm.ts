import { reactive } from 'vue';

export type ConfirmOptions = {
    title: string;
    description?: string;
    /** Label of the confirm button, "Ya, lanjutkan" by default. */
    confirmLabel?: string;
    cancelLabel?: string;
    /** Paints the confirm button red, for deletes and other irreversible actions. */
    destructive?: boolean;
};

type ConfirmState = {
    open: boolean;
    options: Required<ConfirmOptions>;
    resolve: ((confirmed: boolean) => void) | null;
};

const state = reactive<ConfirmState>({
    open: false,
    options: {
        title: '',
        description: '',
        confirmLabel: 'Ya, lanjutkan',
        cancelLabel: 'Batal',
        destructive: false,
    },
    resolve: null,
});

/**
 * Ask the user to confirm an action in a dialog (rendered once by
 * ConfirmDialog in the app layout), instead of the browser's native
 * `confirm()`. Resolves true when confirmed, false when cancelled or closed.
 *
 * ```ts
 * if (!(await confirmAction({ title: 'Hapus paket?', destructive: true }))) {
 *     return;
 * }
 * ```
 */
export function confirmAction(options: ConfirmOptions): Promise<boolean> {
    // A dialog that is still open is answered "no" before the next one shows.
    state.resolve?.(false);

    state.options = {
        description: '',
        confirmLabel: 'Ya, lanjutkan',
        cancelLabel: 'Batal',
        destructive: false,
        ...options,
    };
    state.open = true;

    return new Promise((resolve) => {
        state.resolve = resolve;
    });
}

/** Close the dialog and answer the pending {@see confirmAction} call. */
export function settleConfirm(confirmed: boolean): void {
    const resolve = state.resolve;

    state.open = false;
    state.resolve = null;
    resolve?.(confirmed);
}

export function useConfirmState(): ConfirmState {
    return state;
}
