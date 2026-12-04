<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import ProportionBar from '@/components/charts/ProportionBar.vue';
import type { NetworkOverview } from '@/components/dashboard/types';
import { topology } from '@/routes/network';
import { index as odcsIndex } from '@/routes/network/odcs';
import { index as odpsIndex } from '@/routes/network/odps';
import { index as oltsIndex } from '@/routes/network/olts';

const props = defineProps<{
    network: NetworkOverview;
}>();

const usage = computed(() =>
    props.network.ports_capacity > 0
        ? Math.round(
              (props.network.ports_used / props.network.ports_capacity) * 100,
          )
        : 0,
);

const powerItems = computed(() => [
    {
        key: 'good',
        label: 'Baik',
        value: props.network.power.good,
        tone: 'green' as const,
    },
    {
        key: 'warning',
        label: 'Waspada',
        value: props.network.power.warning,
        tone: 'amber' as const,
    },
    {
        key: 'bad',
        label: 'Buruk',
        value: props.network.power.bad,
        tone: 'pink' as const,
    },
]);

const measuredCount = computed(
    () =>
        props.network.power.good +
        props.network.power.warning +
        props.network.power.bad,
);

const devices = computed(() => [
    { label: 'OLT', value: props.network.olts, href: oltsIndex() },
    { label: 'ODC', value: props.network.odcs, href: odcsIndex() },
    { label: 'ODP', value: props.network.odps, href: odpsIndex() },
]);

function clientLabel(value: number): string {
    return `${value} client`;
}
</script>

<template>
    <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
        <div
            class="flex flex-col gap-4 rounded-xl border border-sidebar-border/70 bg-card p-4 dark:border-sidebar-border"
        >
            <div class="grid grid-cols-3 gap-2">
                <Link
                    v-for="device in devices"
                    :key="device.label"
                    :href="device.href"
                    class="rounded-lg bg-muted/60 p-2.5 text-center transition-colors hover:bg-muted"
                >
                    <p class="text-lg font-semibold tabular-nums">
                        {{ device.value }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        {{ device.label }}
                    </p>
                </Link>
            </div>
            <div class="grid gap-1.5">
                <div class="flex items-baseline justify-between text-sm">
                    <span class="font-medium">Port ODP terpakai</span>
                    <span class="text-xs text-muted-foreground tabular-nums">
                        {{ network.ports_used }} /
                        {{ network.ports_capacity }} ({{ usage }}%)
                    </span>
                </div>
                <div class="h-2.5 w-full overflow-hidden rounded-full bg-muted">
                    <div
                        class="h-full rounded-full transition-all duration-500"
                        :class="
                            usage >= 80
                                ? 'bg-[#eb6834] dark:bg-[#d95926]'
                                : 'bg-[#2a78d6] dark:bg-[#3987e5]'
                        "
                        :style="{ width: `${usage}%` }"
                    />
                </div>
            </div>
            <Link
                :href="topology()"
                class="mt-auto text-xs font-medium text-primary hover:underline"
            >
                Buka topologi →
            </Link>
        </div>

        <div
            class="rounded-xl border border-sidebar-border/70 bg-card p-4 dark:border-sidebar-border"
        >
            <h3 class="text-sm font-medium">Kualitas Sinyal Client</h3>
            <p class="mb-4 text-xs text-muted-foreground">
                Dari perkiraan daya di {{ measuredCount }} client yang sudah
                terpetakan
            </p>
            <ProportionBar :items="powerItems" :format-value="clientLabel" />
        </div>

        <div
            class="rounded-xl border border-sidebar-border/70 bg-card dark:border-sidebar-border"
        >
            <h3
                class="border-b border-sidebar-border/70 px-4 py-3 text-sm font-medium dark:border-sidebar-border"
            >
                ODP Hampir Penuh
                <span
                    v-if="network.nearly_full_count > 0"
                    class="text-muted-foreground"
                    >({{ network.nearly_full_count }})</span
                >
            </h3>
            <p
                v-if="network.nearly_full.length === 0"
                class="px-4 py-3 text-sm text-muted-foreground"
            >
                Semua ODP masih longgar. 🎉
            </p>
            <ul
                v-else
                class="divide-y divide-sidebar-border/70 dark:divide-sidebar-border"
            >
                <li
                    v-for="odp in network.nearly_full"
                    :key="odp.id"
                    class="flex items-center justify-between gap-3 px-4 py-2.5 text-sm"
                >
                    <div class="min-w-0">
                        <p class="truncate font-medium">{{ odp.name }}</p>
                        <p class="text-xs text-muted-foreground">
                            {{ odp.code }}
                        </p>
                    </div>
                    <span
                        class="text-xs font-medium tabular-nums"
                        :class="
                            odp.used >= odp.capacity
                                ? 'text-destructive'
                                : 'text-muted-foreground'
                        "
                    >
                        {{ odp.used }}/{{ odp.capacity }}
                        {{ odp.used >= odp.capacity ? 'penuh' : 'port' }}
                    </span>
                </li>
            </ul>
        </div>
    </div>
</template>
