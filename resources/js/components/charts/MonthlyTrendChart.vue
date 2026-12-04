<script setup lang="ts">
import { computed, ref } from 'vue';
import { compactNumber, niceTicks } from '@/components/charts/scale';

type Point = { label: string; paid: number; pending: number };

const props = withDefaults(
    defineProps<{
        data: Point[];
        formatValue: (value: number) => string;
        paidLabel?: string;
        pendingLabel?: string;
        showPending?: boolean;
        ariaLabel?: string;
    }>(),
    {
        paidLabel: 'Sudah Dibayar',
        pendingLabel: 'Menunggu',
        showPending: true,
        ariaLabel: 'Grafik tren',
    },
);

const emit = defineEmits<{
    select: [index: number];
}>();

const width = 640;
const height = 240;
const paddingLeft = 44;
const paddingRight = 8;
const paddingTop = 12;
const baselineY = 196;
const barGap = 2;

const ticks = computed(() =>
    niceTicks(
        Math.max(0, ...props.data.map((point) => point.paid + point.pending)),
    ),
);
const maxTotal = computed(() => ticks.value[ticks.value.length - 1] || 1);

const plotWidth = width - paddingLeft - paddingRight;
const slotWidth = computed(() => plotWidth / Math.max(props.data.length, 1));
const barWidth = computed(() => Math.min(40, slotWidth.value * 0.55));

// With many bars (e.g. a daily view for a whole month), labeling every one
// collides — thin them out to roughly a dozen visible labels instead.
const labelEvery = computed(() =>
    Math.max(1, Math.ceil(props.data.length / 12)),
);

function scaleY(value: number): number {
    return baselineY - (value / maxTotal.value) * (baselineY - paddingTop);
}

const bars = computed(() =>
    props.data.map((point, index) => {
        const x =
            paddingLeft +
            slotWidth.value * index +
            (slotWidth.value - barWidth.value) / 2;
        const paidHeight = baselineY - scaleY(point.paid);
        const rawPendingHeight = baselineY - scaleY(point.pending);
        const pendingHeight =
            point.paid > 0 && point.pending > 0
                ? Math.max(0, rawPendingHeight - barGap)
                : rawPendingHeight;
        const topY =
            baselineY -
            paidHeight -
            (props.showPending
                ? pendingHeight + (pendingHeight > 0 ? barGap : 0)
                : 0);

        return {
            ...point,
            x,
            paidY: baselineY - paidHeight,
            paidHeight,
            pendingY:
                baselineY -
                paidHeight -
                (pendingHeight > 0 ? barGap : 0) -
                pendingHeight,
            pendingHeight,
            topY,
        };
    }),
);

const hoveredIndex = ref<number | null>(null);

const hovered = computed(() =>
    hoveredIndex.value !== null ? bars.value[hoveredIndex.value] : null,
);

// Tooltip sits just above the hovered bar, clamped so it never spills off
// either edge of the chart.
const tooltipStyle = computed(() => {
    if (!hovered.value) {
        return {};
    }

    const centerPercent =
        ((hovered.value.x + barWidth.value / 2) / width) * 100;

    return {
        left: `${Math.min(85, Math.max(15, centerPercent))}%`,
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
                v-for="(bar, index) in bars"
                :key="bar.label + index"
                class="cursor-pointer outline-none"
                tabindex="0"
                role="button"
                :aria-label="`${bar.label}: ${formatValue(bar.paid)}`"
                @mouseenter="hoveredIndex = index"
                @mouseleave="hoveredIndex = null"
                @focus="hoveredIndex = index"
                @blur="hoveredIndex = null"
                @click="emit('select', index)"
                @keydown.enter="emit('select', index)"
            >
                <rect
                    :x="bar.x - slotWidth * 0.2"
                    :y="paddingTop"
                    :width="barWidth + slotWidth * 0.4"
                    :height="baselineY - paddingTop"
                    rx="6"
                    :class="
                        hoveredIndex === index
                            ? 'fill-[#0b0b0b]/[0.04] dark:fill-white/[0.05]'
                            : 'fill-transparent'
                    "
                />
                <rect
                    v-if="bar.paidHeight > 0"
                    :x="bar.x"
                    :y="bar.paidY"
                    :width="barWidth"
                    :height="bar.paidHeight"
                    rx="4"
                    class="fill-[#2a78d6] transition-opacity duration-150 dark:fill-[#3987e5]"
                    :class="{
                        'opacity-45':
                            hoveredIndex !== null && hoveredIndex !== index,
                    }"
                />
                <rect
                    v-if="showPending && bar.pendingHeight > 0"
                    :x="bar.x"
                    :y="bar.pendingY"
                    :width="barWidth"
                    :height="bar.pendingHeight"
                    rx="4"
                    class="fill-[#eb6834] transition-opacity duration-150 dark:fill-[#d95926]"
                    :class="{
                        'opacity-45':
                            hoveredIndex !== null && hoveredIndex !== index,
                    }"
                />
                <text
                    v-if="index % labelEvery === 0"
                    :x="bar.x + barWidth / 2"
                    :y="baselineY + 18"
                    text-anchor="middle"
                    class="text-[10px]"
                    :class="
                        hoveredIndex === index
                            ? 'fill-[#0b0b0b] font-medium dark:fill-[#f0efec]'
                            : 'fill-[#898781]'
                    "
                >
                    {{ bar.label }}
                </text>
            </g>
        </svg>

        <div
            v-if="hovered"
            class="pointer-events-none absolute z-10 -translate-x-1/2 -translate-y-[calc(100%+8px)] rounded-md border border-sidebar-border/70 bg-popover px-3 py-2 text-xs whitespace-nowrap shadow-lg dark:border-sidebar-border"
            :style="tooltipStyle"
        >
            <p class="mb-1 text-muted-foreground">{{ hovered.label }}</p>
            <p class="flex items-center gap-2">
                <span
                    class="h-0.5 w-3 rounded-full bg-[#2a78d6] dark:bg-[#3987e5]"
                />
                <span class="font-semibold tabular-nums">
                    {{ formatValue(hovered.paid) }}
                </span>
                <span class="text-muted-foreground">{{ paidLabel }}</span>
            </p>
            <p v-if="showPending" class="flex items-center gap-2">
                <span
                    class="h-0.5 w-3 rounded-full bg-[#eb6834] dark:bg-[#d95926]"
                />
                <span class="font-semibold tabular-nums">
                    {{ formatValue(hovered.pending) }}
                </span>
                <span class="text-muted-foreground">{{ pendingLabel }}</span>
            </p>
        </div>

        <div
            v-if="showPending"
            class="mt-2 flex items-center justify-center gap-4 text-xs text-muted-foreground"
        >
            <span class="flex items-center gap-1.5">
                <span
                    class="size-2.5 rounded-sm bg-[#2a78d6] dark:bg-[#3987e5]"
                />
                {{ paidLabel }}
            </span>
            <span class="flex items-center gap-1.5">
                <span
                    class="size-2.5 rounded-sm bg-[#eb6834] dark:bg-[#d95926]"
                />
                {{ pendingLabel }}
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
                    <th scope="col">{{ paidLabel }}</th>
                    <th v-if="showPending" scope="col">{{ pendingLabel }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="(point, index) in data" :key="point.label + index">
                    <th scope="row">{{ point.label }}</th>
                    <td>{{ formatValue(point.paid) }}</td>
                    <td v-if="showPending">{{ formatValue(point.pending) }}</td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
