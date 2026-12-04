<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { Check, Monitor, Moon, Sun } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useAppearance } from '@/composables/useAppearance';
import type { Appearance } from '@/composables/useAppearance';
import { COLOR_THEMES, useColorTheme } from '@/composables/useColorTheme';

const { appearance, resolvedAppearance, updateAppearance } = useAppearance();
const { colorTheme, updateColorTheme } = useColorTheme();

/** Colour themes are saved on the staff profile, so only offer them there. */
const page = usePage();
const canPickColorTheme = computed(() => Boolean(page.props.auth?.user));

const options: { value: Appearance; label: string; icon: typeof Sun }[] = [
    { value: 'light', label: 'Terang', icon: Sun },
    { value: 'dark', label: 'Gelap', icon: Moon },
    { value: 'system', label: 'Ikuti sistem', icon: Monitor },
];

const triggerIcon = computed(() =>
    resolvedAppearance.value === 'dark' ? Moon : Sun,
);
</script>

<template>
    <DropdownMenu>
        <DropdownMenuTrigger as-child>
            <Button variant="ghost" size="icon" aria-label="Ganti tema">
                <component :is="triggerIcon" class="size-5" />
            </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end" class="w-48">
            <DropdownMenuItem
                v-for="option in options"
                :key="option.value"
                class="cursor-pointer"
                @select="updateAppearance(option.value)"
            >
                <component :is="option.icon" class="size-4" />
                <span class="flex-1">{{ option.label }}</span>
                <Check v-if="appearance === option.value" class="size-4" />
            </DropdownMenuItem>

            <template v-if="canPickColorTheme">
                <DropdownMenuSeparator />
                <DropdownMenuLabel class="text-xs text-muted-foreground">
                    Tema warna
                </DropdownMenuLabel>
                <DropdownMenuItem
                    v-for="theme in COLOR_THEMES"
                    :key="theme.value"
                    class="cursor-pointer"
                    @select="updateColorTheme(theme.value)"
                >
                    <span
                        class="size-3.5 rounded-full border border-black/10"
                        :style="{ backgroundColor: theme.swatches[2] }"
                        aria-hidden="true"
                    />
                    <span class="flex-1">{{ theme.label }}</span>
                    <Check v-if="colorTheme === theme.value" class="size-4" />
                </DropdownMenuItem>
            </template>
        </DropdownMenuContent>
    </DropdownMenu>
</template>
