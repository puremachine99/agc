import { ref } from 'vue';

/** Shared across the navbar triggers and the one search dialog. */
const isOpen = ref(false);

export function useGlobalSearch() {
    return {
        isOpen,
        open: () => (isOpen.value = true),
        close: () => (isOpen.value = false),
        toggle: () => (isOpen.value = !isOpen.value),
    };
}

/** Shortcut hint for the user's platform: ⌘K on Apple devices, Ctrl K elsewhere. */
export function searchShortcutLabel(): string {
    if (typeof navigator === 'undefined') {
        return 'Ctrl K';
    }

    return /Mac|iPhone|iPad/i.test(navigator.platform || navigator.userAgent)
        ? '⌘K'
        : 'Ctrl K';
}
