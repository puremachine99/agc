import { router } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import type { FlashToast } from '@/types/ui';

let isErrorToastSuppressed = false;

/**
 * A form that shows its validation errors inline (e.g. inside a dialog)
 * turns the global "Gagal menyimpan" toast off while it submits, so the
 * same message isn't shown twice.
 */
export function suppressErrorToast(suppressed: boolean): void {
    isErrorToastSuppressed = suppressed;
}

export function initializeFlashToast(): void {
    router.on('flash', (event) => {
        const flash = (event as CustomEvent).detail?.flash;
        const data = flash?.toast as FlashToast | undefined;

        if (!data) {
            return;
        }

        toast[data.type](data.message);
    });

    // Validation errors on fields a form doesn't render (e.g. `fotos.0`) would
    // otherwise fail silently, so always surface the first one as a toast.
    router.on('error', (event) => {
        if (isErrorToastSuppressed) {
            return;
        }

        const errors = (event as CustomEvent).detail?.errors as
            Record<string, string> | undefined;
        const messages = Object.values(errors ?? {});

        if (messages.length === 0) {
            return;
        }

        toast.error(
            messages.length > 1
                ? `Gagal menyimpan: ${messages[0]} (+${messages.length - 1} lainnya)`
                : `Gagal menyimpan: ${messages[0]}`,
        );
    });

    router.on('httpException', (event) => {
        const status = (event as CustomEvent).detail?.response?.status as
            number | undefined;

        if (status === 413) {
            toast.error('Gagal menyimpan: ukuran file terlalu besar.');

            return;
        }

        if (status !== undefined && status >= 500) {
            toast.error(
                'Terjadi kesalahan server. Silakan coba lagi atau hubungi admin.',
            );
        }
    });
}
