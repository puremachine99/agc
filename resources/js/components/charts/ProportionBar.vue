<script setup lang="ts">
import { computed } from 'vue';

export type ProportionTone = 'blue' | 'orange' | 'green' | 'amber' | 'pink';

type Item = {
    key: string;
    label: string;
    value: number;
    /** Secondary text after the label, e.g. "12 invoice". */
    hint?: string;
    tone?: ProportionTone;
};

const props = withDefaults(
    defineProps<{
        items: Item[];
        formatValue: (value: number) => string;
        /** Item key to mark as the active filter. */
        activeKey?: string | null;
        /** Rows emit `select` when clicked (used to apply a filter). */
        selectable?: boolean;
    }>(),
    {
        activeKey: null,
        selectable: false,
    },
);

const emit = defineEmits<{
    select: [key: string];
}>();

const toneClass: Record<ProportionTone, string> = {
    blue: 'bg-[#2a78d6] dark:bg-[#3987e5]',
    orange: 'bg-[#eb6834] dark:bg-[#d95926]',
    green: 'bg-[#1baf7a] dark:bg-[#199e70]',
    amber: 'bg-[#eda100] dark:bg-[#c98500]',
    pink: 'bg-[#e87ba4] dark:bg-[#d55181]',
};
const fallbackTones: ProportionTone[] = [
    'blue',
    'orange',
    'green',
    'amber',
    'pink',
];

const total = computed(() =>
    props.items.reduce((sum, item) => sum + Math.max(0, item.value), 0),
);

const rows = computed(() =>
    props.items.map((item, index) => ({
        ...item,
        color: toneClass[
            item.tone ?? fallbackTones[index % fallbackTones.length]
        ],
        share:
            total.value > 0 ? (Math.max(0, item.value) / total.value) * 100 : 0,
    })),
);

function formatShare(share: number): string {
    return `${share.toLocaleString('id-ID', { maximumFractionDigits: share < 10 ? 1 : 0 })}%`;
}
</script>

<template>
    <div class="flex flex-col gap-3">
        <div
            class="flex h-2.5 w-full gap-0.5 overflow-hidden rounded-full bg-muted"
            role="img"
            :aria-label="
                rows
                    .map((row) => `${row.label} ${formatShare(row.share)}`)
                    .join(', ')
            "
        >
            <div
                v-for="row in rows.filter((row) => row.share > 0)"
                :key="row.key"
                class="h-full first:rounded-l-full last:rounded-r-full"
                :class="row.color"
                :style="{ width: `${row.share}%` }"
            />
        </div>

        <ul class="flex flex-col gap-0.5 text-xs">
            <li v-for="row in rows" :key="row.key">
                <component
                    :is="selectable ? 'button' : 'div'"
                    :type="selectable ? 'button' : undefined"
                    class="flex w-full items-center justify-between gap-3 rounded-md px-1.5 py-1 text-left"
                    :class="[
                        selectable
                            ? 'transition-colors hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none'
                            : '',
                        activeKey === row.key ? 'bg-muted' : '',
                    ]"
                    @click="selectable && emit('select', row.key)"
                >
                    <span class="flex min-w-0 items-center gap-1.5">
                        <span
                            class="size-2 shrink-0 rounded-full"
                            :class="row.color"
                        />
                        <span class="truncate">{{ row.label }}</span>
                        <span v-if="row.hint" class="text-muted-foreground">
                            · {{ row.hint }}
                        </span>
                    </span>
                    <span
                        class="flex shrink-0 items-baseline gap-2 tabular-nums"
                    >
                        <span class="font-medium">{{
                            formatValue(row.value)
                        }}</span>
                        <span class="w-10 text-right text-muted-foreground">
                            {{ formatShare(row.share) }}
                        </span>
                    </span>
                </component>
            </li>
        </ul>
    </div>
</template>
