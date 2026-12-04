import { ref, watch } from 'vue';

export type ViewMode = 'table' | 'grid';

export function useViewMode(key: string, defaultMode: ViewMode = 'table') {
    const storageKey = `view-mode:${key}`;
    const stored =
        typeof window !== 'undefined'
            ? window.localStorage.getItem(storageKey)
            : null;

    const mode = ref<ViewMode>(
        stored === 'table' || stored === 'grid' ? stored : defaultMode,
    );

    watch(mode, (value) => {
        if (typeof window !== 'undefined') {
            window.localStorage.setItem(storageKey, value);
        }
    });

    return mode;
}
