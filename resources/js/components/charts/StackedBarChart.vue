<script setup lang="ts">
import { computed, ref } from 'vue';
import { compactNumber, niceTicks } from '@/components/charts/scale';

type Series = { key: string; label: string };
type Row = { label: string; values: Record<string, number> };

const props = withDefaults(
    defineProps<{
        rows: Row[];
        /** Bottom-to-top stacking order; up to four series. */
        series: Series[];
        formatValue: (value: number) => string;
        ariaLabel?: string;
        /** Chart height in viewBox units; the width always fills the card. */
        height?: number;
        /** Row to keep highlighted, e.g. the period the table is filtered to. */
        activeIndex?: number | null;
    }>(),
    {
        ariaLabel: 'Grafik',
        height: 200,
        activeIndex: null,
    },
);

const emit = defineEmits<{
    select: [index: number];
}>();

// Categorical slots of the shared chart palette, light + dark steps.
const seriesFill = [
    'fill-[#2a78d6] dark:fill-[#3987e5]',
    'fill-[#eb6834] dark:fill-[#d95926]',
    'fill-[#1baf7a] dark:fill-[#199e70]',
    'fill-[#eda100] dark:fill-[#c98500]',
];
const seriesSwatch = [
    'bg-[#2a78d6] dark:bg-[#3987e5]',
    'bg-[#eb6834] dark:bg-[#d95926]',
    'bg-[#1baf7a] dark:bg-[#199e70]',
    'bg-[#eda100] dark:bg-[#c98500]',
];

const width = 640;
const paddingLeft = 44;
const paddingRight = 8;
const paddingTop = 10;
const baselineY = computed(() => props.height - 26);
const segmentGap = 1.5;

function rowTotal(row: Row): number {
    return props.series.reduce((sum, s) => sum + (row.values[s.key] ?? 0), 0);
}

const ticks = computed(() =>
    niceTicks(Math.max(0, ...props.rows.map((row) => rowTotal(row)))),
);
const maxTotal = computed(() => ticks.value[ticks.value.length - 1] || 1);

const plotWidth = width - paddingLeft - paddingRight;
const slotWidth = computed(() => plotWidth / Math.max(props.rows.length, 1));
const barWidth = computed(() => Math.min(32, slotWidth.value * 0.62));

// Thin out the axis labels so a 31-day range stays readable.
const labelEvery = computed(() =>
    Math.max(1, Math.ceil(props.rows.length / 12)),
);

function scaleY(value: number): number {
    return (
        baselineY.value -
        (value / maxTotal.value) * (baselineY.value - paddingTop)
    );
}

const bars = computed(() =>
    props.rows.map((row, index) => {
        const x =
            paddingLeft +
            slotWidth.value * index +
            (slotWidth.value - barWidth.value) / 2;
        let cursor = baselineY.value;

        const segments = props.series
            .map((s, seriesIndex) => {
                const value = row.values[s.key] ?? 0;
                const rawHeight = baselineY.value - scaleY(value);

                if (rawHeight <= 0) {
                    return null;
                }

                const isFirst = cursor === baselineY.value;
                const height = Math.max(
                    1,
                    rawHeight - (isFirst ? 0 : segmentGap),
                );
                const y = cursor - (isFirst ? 0 : segmentGap) - height;
                cursor = y;

                return { key: s.key, seriesIndex, y, height };
            })
            .filter((segment) => segment !== null);

        return { row, x, segments, topY: cursor, total: rowTotal(row) };
    }),
);

const hoveredIndex = ref<number | null>(null);
const focusIndex = computed(() => hoveredIndex.value ?? props.activeIndex);
const hovered = computed(() =>
    hoveredIndex.value !== null ? bars.value[hoveredIndex.value] : null,
);

const tooltipStyle = computed(() => {
    if (!hovered.value) {
        return {};
    }

    const centerPercent =
        ((hovered.value.x + barWidth.value / 2) / width) * 100;

    return {
        left: `${Math.min(85, Math.max(15, centerPercent))}%`,
        top: `${(Math.max(paddingTop, hovered.value.topY) / props.height) * 100}%`,
    };
});
</script>

<template>
    <div class="relative">
        <svg
            :viewBox="`0 0 ${width} ${height}`"
            class="w-full overflow-visible"
            role="img"
            :aria-label="ariaLabel"
        >
            <g v-for="tick in ticks" :key="tick">
                <line
                    :x1="paddingLeft"
                    :x2="width - paddingRight"
                    :y1="scaleY(tick)"
                    :y2="scaleY(tick)"
                    class="stroke-[#e4e3de] dark:stroke-[#2c2c2a]"
                    :stroke-dasharray="tick === 0 ? undefined : '3 4'"
                    stroke-width="1"
                />
                <text
                    :x="paddingLeft - 8"
                    :y="scaleY(tick) + 3"
                    text-anchor="end"
                    class="fill-[#898781] text-[10px] tabular-nums"
                >
                    {{ compactNumber(tick) }}
                </text>
            </g>

            <g
                v-for="(bar, index) in bars"
                :key="bar.row.label + index"
                class="cursor-pointer outline-none"
                tabindex="0"
                role="button"
                :aria-label="`${bar.row.label}: ${formatValue(bar.total)}`"
                @mouseenter="hoveredIndex = index"
                @mouseleave="hoveredIndex = null"
                @focus="hoveredIndex = index"
                @blur="hoveredIndex = null"
                @click="emit('select', index)"
                @keydown.enter="emit('select', index)"
            >
                <rect
                    :x="paddingLeft + slotWidth * index + 1"
                    :y="paddingTop"
                    :width="Math.max(0, slotWidth - 2)"
                    :height="baselineY - paddingTop"
                    rx="5"
                    :class="
                        focusIndex === index
                            ? 'fill-[#0b0b0b]/[0.05] dark:fill-white/[0.06]'
                            : 'fill-transparent'
                    "
                />
                <rect
                    v-for="segment in bar.segments"
                    :key="segment.key"
                    :x="bar.x"
                    :y="segment.y"
                    :width="barWidth"
                    :height="segment.height"
                    rx="3"
                    class="transition-opacity duration-150"
                    :class="[
                        seriesFill[segment.seriesIndex],
                        focusIndex !== null && focusIndex !== index
                            ? 'opacity-45'
                            : '',
                    ]"
                />
                <text
                    v-if="index % labelEvery === 0"
                    :x="bar.x + barWidth / 2"
                    :y="baselineY + 16"
                    text-anchor="middle"
                    class="text-[10px]"
                    :class="
                        focusIndex === index
                            ? 'fill-[#0b0b0b] font-medium dark:fill-[#f0efec]'
                            : 'fill-[#898781]'
                    "
                >
                    {{ bar.row.label }}
                </text>
            </g>
        </svg>

        <div
            v-if="hovered"
            class="pointer-events-none absolute z-10 -translate-x-1/2 -translate-y-[calc(100%+8px)] rounded-md border border-sidebar-border/70 bg-popover px-3 py-2 text-xs whitespace-nowrap shadow-lg dark:border-sidebar-border"
            :style="tooltipStyle"
        >
            <p class="mb-1 text-muted-foreground">{{ hovered.row.label }}</p>
            <p
                v-for="(s, seriesIndex) in [...series].reverse()"
                :key="s.key"
                class="flex items-center gap-2"
            >
                <span
                    class="h-0.5 w-3 rounded-full"
                    :class="seriesSwatch[series.length - 1 - seriesIndex]"
                />
                <span class="font-semibold tabular-nums">
                    {{ formatValue(hovered.row.values[s.key] ?? 0) }}
                </span>
                <span class="text-muted-foreground">{{ s.label }}</span>
            </p>
            <p
                v-if="series.length > 1"
                class="mt-1 border-t border-sidebar-border/70 pt-1 font-medium tabular-nums dark:border-sidebar-border"
            >
                Total {{ formatValue(hovered.total) }}
            </p>
        </div>

        <div
            class="mt-1 flex flex-wrap items-center justify-center gap-x-4 gap-y-1 text-xs text-muted-foreground"
        >
            <span
                v-for="(s, seriesIndex) in series"
                :key="s.key"
                class="flex items-center gap-1.5"
            >
                <span
                    class="size-2.5 rounded-sm"
                    :class="seriesSwatch[seriesIndex]"
                />
                {{ s.label }}
            </span>
        </div>

        <table class="sr-only">
            <caption>
                {{
                    ariaLabel
                }}
            </caption>
            <thead>
                <tr>
                    <th scope="col">Periode</th>
                    <th v-for="s in series" :key="s.key" scope="col">
                        {{ s.label }}
                    </th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="(row, index) in rows" :key="row.label + index">
                    <th scope="row">{{ row.label }}</th>
                    <td v-for="s in series" :key="s.key">
                        {{ formatValue(row.values[s.key] ?? 0) }}
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
