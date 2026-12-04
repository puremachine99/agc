<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowDownRight, ArrowUpRight, Minus } from '@lucide/vue';
import type { Component } from 'vue';
import { computed } from 'vue';

const props = withDefaults(
    defineProps<{
        label: string;
        value: string | number;
        icon?: Component;
        hint?: string;
        /** Change vs the previous period, in percent (null = no comparison). */
        delta?: number | null;
        /** Set when a rise is bad news (e.g. expenses), to flip the colour. */
        deltaInverted?: boolean;
        deltaLabel?: string;
        href?: string | { url: string; method: string };
    }>(),
    {
        icon: undefined,
        hint: undefined,
        delta: null,
        deltaInverted: false,
        deltaLabel: 'vs bulan lalu',
        href: undefined,
    },
);

// Status colours are paired with an arrow icon and a text label, so the
// direction never relies on colour alone.
const deltaTone = computed(() => {
    if (props.delta === null || Math.abs(props.delta) < 0.5) {
        return 'neutral';
    }

    const isRise = props.delta > 0;

    return isRise !== props.deltaInverted ? 'good' : 'critical';
});

const deltaIcon = computed(() => {
    if (props.delta === null || Math.abs(props.delta) < 0.5) {
        return Minus;
    }

    return props.delta > 0 ? ArrowUpRight : ArrowDownRight;
});
</script>

<template>
    <component
        :is="href ? Link : 'div'"
        :href="href"
        class="group flex flex-col gap-3 rounded-xl border border-sidebar-border/70 bg-card p-4 transition-all dark:border-sidebar-border"
        :class="
            href
                ? 'hover:-translate-y-0.5 hover:border-foreground/20 hover:shadow-md focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none'
                : ''
        "
    >
        <div class="flex items-start justify-between gap-2">
            <p class="text-sm text-muted-foreground">{{ label }}</p>
            <span
                v-if="icon"
                class="flex size-8 items-center justify-center rounded-lg bg-muted text-muted-foreground transition-colors group-hover:text-foreground"
            >
                <component :is="icon" class="size-4" />
            </span>
        </div>

        <p class="text-2xl font-semibold tracking-tight tabular-nums">
            {{ value }}
        </p>

        <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs">
            <span
                v-if="delta !== null"
                class="inline-flex items-center gap-0.5 font-medium tabular-nums"
            >
                <component
                    :is="deltaIcon"
                    class="size-3.5"
                    :class="{
                        'text-[#0ca30c]': deltaTone === 'good',
                        'text-[#d03b3b]': deltaTone === 'critical',
                        'text-muted-foreground': deltaTone === 'neutral',
                    }"
                />
                {{
                    Math.abs(delta).toLocaleString('id-ID', {
                        maximumFractionDigits: 1,
                    })
                }}%
                <span class="font-normal text-muted-foreground">
                    {{ deltaLabel }}
                </span>
            </span>
            <span v-if="hint" class="text-muted-foreground">{{ hint }}</span>
        </div>
    </component>
</template>
