import { router, usePage } from '@inertiajs/vue3';
import type { ComputedRef } from 'vue';
import { computed, watch } from 'vue';
import { update as updateThemeRoute } from '@/routes/theme';

export type ColorTheme = 'default' | 'tech' | 'lux' | 'professional';

export type ColorThemeOption = {
    value: ColorTheme;
    label: string;
    description: string;
    /** Preview swatches: background, surface, primary, accent. */
    swatches: [string, string, string, string];
};

export const COLOR_THEMES: ColorThemeOption[] = [
    {
        value: 'default',
        label: 'Default',
        description: 'Netral hitam-putih, tampilan bawaan.',
        swatches: ['#ffffff', '#f5f5f5', '#171717', '#e5e5e5'],
    },
    {
        value: 'tech',
        label: 'Tech',
        description: 'Hijau neon, sidebar gelap, sudut tegas.',
        swatches: ['#f5f7fa', '#0b1220', '#10b981', '#06b6d4'],
    },
    {
        value: 'lux',
        label: 'Lux',
        description: 'Hijau hutan & emas, judul serif elegan.',
        swatches: ['#fbf8f1', '#0f2a1e', '#14532d', '#c9a45c'],
    },
    {
        value: 'professional',
        label: 'Profesional',
        description: 'Hijau korporat, bersih dan rapi.',
        swatches: ['#f7f9f8', '#ffffff', '#15803d', '#0369a1'],
    },
];

function isColorTheme(value: unknown): value is ColorTheme {
    return COLOR_THEMES.some((theme) => theme.value === value);
}

export function applyColorTheme(theme: ColorTheme): void {
    if (typeof document === 'undefined') {
        return;
    }

    document.documentElement.dataset.theme = theme;
}

export function useColorTheme(): {
    colorTheme: ComputedRef<ColorTheme>;
    updateColorTheme: (theme: ColorTheme) => void;
} {
    const page = usePage();

    const colorTheme = computed<ColorTheme>(() => {
        const saved = page.props.auth?.user?.theme;

        return isColorTheme(saved) ? saved : 'default';
    });

    function updateColorTheme(theme: ColorTheme) {
        // Apply instantly; the saved profile value follows from the server.
        applyColorTheme(theme);

        router.patch(
            updateThemeRoute.url(),
            { theme },
            {
                preserveScroll: true,
                preserveState: true,
                onError: () => applyColorTheme(colorTheme.value),
            },
        );
    }

    return { colorTheme, updateColorTheme };
}

/**
 * Keep `<html data-theme>` in step with the signed-in user's saved theme
 * across client-side visits (e.g. after impersonating someone else).
 */
export function useSyncColorTheme(): void {
    const { colorTheme } = useColorTheme();

    watch(colorTheme, (theme) => applyColorTheme(theme), { immediate: true });
}
