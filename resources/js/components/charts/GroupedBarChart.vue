<script setup lang="ts">
import { computed, ref } from 'vue';
import { compactNumber, niceTicks } from '@/components/charts/scale';

type Series = { key: string; label: string };
type Row = { label: string; values: Record<string, number> };

const props = withDefaults(
    defineProps<{
        rows: Row[];
        series: [Series, Series];
        formatValue: (value: number) => string;
        ariaLabel?: string;
        /** Extra line shown at the bottom of the tooltip, e.g. a net figure. */
        footer?: (row: Row) => string | null;
    }>(),
    {
        ariaLabel: 'Grafik perbandingan',
        footer: undefined,
    },
);

const emit = defineEmits<{
    select: [index: number];
}>();

// Categorical slots 1 and 2 of the shared chart palette, light + dark steps.
const seriesFill = [
    'fill-[#2a78d6] dark:fill-[#3987e5]',
    'fill-[#eb6834] dark:fill-[#d95926]',
];
const seriesSwatch = [
    'bg-[#2a78d6] dark:bg-[#3987e5]',
    'bg-[#eb6834] dark:bg-[#d95926]',
];

const width = 640;
const height = 240;
const paddingLeft = 44;
const paddingRight = 8;
const paddingTop = 12;
const baselineY = 196;
const innerGap = 2;

const ticks = computed(() =>
    niceTicks(
        Math.max(
            0,
            ...props.rows.flatMap((row) =>
                props.series.map((s) => row.values[s.key] ?? 0),
            ),
        ),
    ),
);
const maxValue = computed(() => ticks.value[ticks.value.length - 1] || 1);

const plotWidth = width - paddingLeft - paddingRight;
const slotWidth = computed(() => plotWidth / Math.max(props.rows.length, 1));
const barWidth = computed(() =>
    Math.min(18, (slotWidth.value * 0.7 - innerGap) / 2),
);

function scaleY(value: number): number {
    return baselineY - (value / maxValue.value) * (baselineY - paddingTop);
}

const groups = computed(() =>
    props.rows.map((row, index) => {
        const groupWidth = barWidth.value * 2 + innerGap;
        const x =
            paddingLeft +
            slotWidth.value * index +
            (slotWidth.value - groupWidth) / 2;

        return {
            row,
            x,
            center: x + groupWidth / 2,
            bars: props.series.map((s, seriesIndex) => {
                const value = row.values[s.key] ?? 0;
                const y = scaleY(value);

                return {
                    key: s.key,
                    x: x + seriesIndex * (barWidth.value + innerGap),
                    y,
                    height: baselineY - y,
                };
            }),
            topY: Math.min(
                ...props.series.map((s) => scaleY(row.values[s.key] ?? 0)),
            ),
        };
    }),
);

const hoveredIndex = ref<number | null>(null);
const hovered = computed(() =>
    hoveredIndex.value !== null ? groups.value[hoveredIndex.value] : null,
);

const tooltipStyle = computed(() => {
    if (!hovered.value) {
        return {};
    }

    return {
        left: `${Math.min(85, Math.max(15, (hovered.value.center / width) * 100))}%`,
        top: `${(Math.max(paddingTop, hovered.value.topY) / height) * 100}%`,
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
                v-for="(group, index) in groups"
                :key="group.row.label + index"
                class="cursor-pointer outline-none"
                tabindex="0"
                role="button"
                :aria-label="group.row.label"
                @mouseenter="hoveredIndex = index"
                @mouseleave="hoveredIndex = null"
                @focus="hoveredIndex = index"
                @blur="hoveredIndex = null"
                @click="emit('select', index)"
                @keydown.enter="emit('select', index)"
            >
                <rect
                    :x="paddingLeft + slotWidth * index + 2"
                    :y="paddingTop"
                    :width="slotWidth - 4"
                    :height="baselineY - paddingTop"
                    rx="6"
                    :class="
                        hoveredIndex === index
                            ? 'fill-[#0b0b0b]/[0.04] dark:fill-white/[0.05]'
                            : 'fill-transparent'
                    "
                />
                <rect
                    v-for="(bar, seriesIndex) in group.bars"
                    v-show="bar.height > 0"
                    :key="bar.key"
                    :x="bar.x"
                    :y="bar.y"
                    :width="barWidth"
                    :height="bar.height"
                    rx="3"
                    class="transition-opacity duration-150"
                    :class="[
                        seriesFill[seriesIndex],
                        hoveredIndex !== null && hoveredIndex !== index
                            ? 'opacity-45'
                            : '',
                    ]"
                />
                <text
                    :x="group.center"
                    :y="baselineY + 18"
                    text-anchor="middle"
                    class="text-[10px]"
                    :class="
                        hoveredIndex === index
                            ? 'fill-[#0b0b0b] font-medium dark:fill-[#f0efec]'
                            : 'fill-[#898781]'
                    "
                >
                    {{ group.row.label }}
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
                v-for="(s, seriesIndex) in series"
                :key="s.key"
                class="flex items-center gap-2"
            >
                <span
                    class="h-0.5 w-3 rounded-full"
                    :class="seriesSwatch[seriesIndex]"
                />
                <span class="font-semibold tabular-nums">
                    {{ formatValue(hovered.row.values[s.key] ?? 0) }}
                </span>
                <span class="text-muted-foreground">{{ s.label }}</span>
            </p>
            <p
                v-if="footer && footer(hovered.row)"
                class="mt-1 border-t border-sidebar-border/70 pt-1 font-medium dark:border-sidebar-border"
            >
                {{ footer(hovered.row) }}
            </p>
        </div>

        <div
            class="mt-2 flex items-center justify-center gap-4 text-xs text-muted-foreground"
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
