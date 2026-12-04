<script setup lang="ts">
import { computed } from 'vue';

type Item = {
    label: string;
    value: number;
    /** Overrides the palette colour, e.g. a severity ramp. */
    colorClass?: string;
    hint?: string;
};

const props = defineProps<{
    items: Item[];
    formatValue: (value: number) => string;
}>();

const seriesColors = [
    'bg-[#2a78d6] dark:bg-[#3987e5]',
    'bg-[#eb6834] dark:bg-[#d95926]',
    'bg-[#1baf7a] dark:bg-[#199e70]',
    'bg-[#eda100] dark:bg-[#c98500]',
    'bg-[#e87ba4] dark:bg-[#d55181]',
];

const maxValue = computed(() =>
    Math.max(1, ...props.items.map((item) => item.value)),
);
</script>

<template>
    <div class="flex flex-col gap-3">
        <div
            v-for="(item, index) in items"
            :key="item.label"
            class="flex flex-col gap-1"
        >
            <div class="flex items-center justify-between text-xs">
                <span class="flex items-center gap-1.5 text-muted-foreground">
                    <span
                        class="size-2 rounded-full"
                        :class="
                            item.colorClass ??
                            seriesColors[index % seriesColors.length]
                        "
                    />
                    {{ item.label }}
                    <span v-if="item.hint" class="text-muted-foreground/80">
                        · {{ item.hint }}
                    </span>
                </span>
                <span class="font-medium tabular-nums">{{
                    formatValue(item.value)
                }}</span>
            </div>
            <div class="h-2 w-full overflow-hidden rounded-full bg-muted">
                <div
                    class="h-full rounded-full"
                    :class="
                        item.colorClass ??
                        seriesColors[index % seriesColors.length]
                    "
                    :style="{
                        width: `${Math.max(2, (item.value / maxValue) * 100)}%`,
                    }"
                />
            </div>
        </div>
    </div>
</template>
