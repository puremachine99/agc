<script setup lang="ts">
import { Check } from '@lucide/vue';
import { COLOR_THEMES, useColorTheme } from '@/composables/useColorTheme';

const { colorTheme, updateColorTheme } = useColorTheme();
</script>

<template>
    <div
        role="radiogroup"
        aria-label="Tema warna"
        class="grid grid-cols-1 gap-3 sm:grid-cols-2"
    >
        <button
            v-for="option in COLOR_THEMES"
            :key="option.value"
            type="button"
            role="radio"
            :aria-checked="colorTheme === option.value"
            :class="[
                'group relative flex cursor-pointer flex-col gap-3 rounded-lg border p-3 text-left transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                colorTheme === option.value
                    ? 'border-primary bg-accent/40'
                    : 'border-border hover:bg-muted/60',
            ]"
            @click="updateColorTheme(option.value)"
        >
            <!-- Mini preview: sidebar strip + page with a primary button. -->
            <div
                class="flex h-16 overflow-hidden rounded-md border border-black/10"
                :style="{ backgroundColor: option.swatches[0] }"
                aria-hidden="true"
            >
                <div
                    class="w-1/4"
                    :style="{ backgroundColor: option.swatches[1] }"
                />
                <div class="flex flex-1 flex-col justify-center gap-1.5 px-3">
                    <div
                        class="h-1.5 w-2/3 rounded-full"
                        :style="{ backgroundColor: option.swatches[3] }"
                    />
                    <div
                        class="h-4 w-14 rounded"
                        :style="{ backgroundColor: option.swatches[2] }"
                    />
                </div>
            </div>

            <div class="flex items-start justify-between gap-2">
                <div>
                    <p class="text-sm font-medium">{{ option.label }}</p>
                    <p class="text-xs text-muted-foreground">
                        {{ option.description }}
                    </p>
                </div>
                <Check
                    v-if="colorTheme === option.value"
                    class="size-4 shrink-0 text-primary"
                    aria-hidden="true"
                />
            </div>
        </button>
    </div>
</template>
