<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Contact, HardHat, UserCheck, Users } from '@lucide/vue';
import { computed } from 'vue';
import MonthlyTrendChart from '@/components/charts/MonthlyTrendChart.vue';
import ProportionBar from '@/components/charts/ProportionBar.vue';
import type { PeopleOverview } from '@/components/dashboard/types';
import { index as clientsIndex } from '@/routes/clients';
import { index as salesIndex } from '@/routes/sales';
import { index as teknisiIndex } from '@/routes/teknisi';
import { index as usersIndex } from '@/routes/users';

const props = defineProps<{
    people: PeopleOverview;
}>();

const clientTotal = computed(() => {
    const clients = props.people.clients;

    return (
        clients.active +
        clients.pending_installation +
        clients.suspended +
        clients.inactive
    );
});

const clientBreakdown = computed(() => [
    {
        key: 'active',
        label: 'Aktif',
        value: props.people.clients.active,
        tone: 'blue' as const,
    },
    {
        key: 'pending_installation',
        label: 'Menunggu pasang',
        value: props.people.clients.pending_installation,
        tone: 'amber' as const,
    },
    {
        key: 'suspended',
        label: 'Suspend',
        value: props.people.clients.suspended,
        tone: 'orange' as const,
    },
    {
        key: 'inactive',
        label: 'Nonaktif',
        value: props.people.clients.inactive,
        tone: 'pink' as const,
    },
]);

const growthTotal = computed(() =>
    props.people.growth.reduce((sum, point) => sum + point.paid, 0),
);

const busiestLoad = computed(() =>
    Math.max(1, ...props.people.teknisi_load.map((row) => row.open)),
);

function countLabel(value: number): string {
    return `${value.toLocaleString('id-ID')} client`;
}

const teamTiles = computed(() => [
    {
        label: 'Sales aktif',
        value: props.people.team.sales,
        icon: Contact,
        href: salesIndex(),
    },
    {
        label: 'Teknisi',
        value: props.people.team.teknisi,
        icon: HardHat,
        href: teknisiIndex(),
    },
    {
        label: 'Collector',
        value: props.people.team.collectors,
        icon: UserCheck,
        href: usersIndex(),
    },
    {
        label: 'Akun staf',
        value: props.people.team.users,
        icon: Users,
        href: usersIndex(),
    },
]);
</script>

<template>
    <div class="flex flex-col gap-4">
        <div class="grid grid-cols-1 gap-4 xl:grid-cols-3">
            <Link
                :href="clientsIndex()"
                class="flex flex-col gap-4 rounded-xl border border-sidebar-border/70 bg-card p-4 transition-colors hover:border-foreground/20 dark:border-sidebar-border"
            >
                <div>
                    <h3 class="text-sm font-medium">Client</h3>
                    <p class="text-xs text-muted-foreground">
                        +{{ people.clients.new_this_month }} baru bulan ini
                        <template v-if="people.clients.trashed > 0">
                            · {{ people.clients.trashed }} di sampah
                        </template>
                    </p>
                </div>
                <p class="text-4xl font-semibold tracking-tight tabular-nums">
                    {{ clientTotal.toLocaleString('id-ID') }}
                    <span class="text-sm font-normal text-muted-foreground">
                        total
                    </span>
                </p>
                <ProportionBar
                    :items="clientBreakdown"
                    :format-value="countLabel"
                />
            </Link>

            <div
                class="rounded-xl border border-sidebar-border/70 bg-card p-4 xl:col-span-2 dark:border-sidebar-border"
            >
                <div class="mb-4">
                    <h3 class="text-sm font-medium">Client Baru per Bulan</h3>
                    <p class="text-xs text-muted-foreground">
                        {{ growthTotal.toLocaleString('id-ID') }} client
                        bergabung dalam 12 bulan terakhir
                    </p>
                </div>
                <MonthlyTrendChart
                    :data="people.growth"
                    :format-value="countLabel"
                    paid-label="Client baru"
                    :show-pending="false"
                    aria-label="Client baru per bulan"
                />
            </div>
        </div>

        <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <Link
                v-for="tile in teamTiles"
                :key="tile.label"
                :href="tile.href"
                class="flex items-center gap-3 rounded-xl border border-sidebar-border/70 bg-card p-3 transition-colors hover:bg-muted/50 dark:border-sidebar-border"
            >
                <span
                    class="flex size-9 items-center justify-center rounded-lg bg-muted text-muted-foreground"
                >
                    <component :is="tile.icon" class="size-4" />
                </span>
                <div>
                    <p class="text-lg leading-tight font-semibold tabular-nums">
                        {{ tile.value }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        {{ tile.label }}
                    </p>
                </div>
            </Link>
        </div>

        <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
            <div
                class="rounded-xl border border-sidebar-border/70 bg-card dark:border-sidebar-border"
            >
                <h3
                    class="border-b border-sidebar-border/70 px-4 py-3 text-sm font-medium dark:border-sidebar-border"
                >
                    Sales Teratas Bulan Ini
                </h3>
                <p
                    v-if="people.top_sales.length === 0"
                    class="px-4 py-3 text-sm text-muted-foreground"
                >
                    Belum ada sales aktif.
                </p>
                <ol
                    v-else
                    class="divide-y divide-sidebar-border/70 dark:divide-sidebar-border"
                >
                    <li
                        v-for="(sales, index) in people.top_sales"
                        :key="sales.id"
                        class="flex items-center justify-between gap-3 px-4 py-2.5 text-sm"
                    >
                        <div class="flex min-w-0 items-center gap-3">
                            <span
                                class="w-4 text-xs text-muted-foreground tabular-nums"
                                >{{ index + 1 }}</span
                            >
                            <span class="truncate font-medium">{{
                                sales.name
                            }}</span>
                        </div>
                        <span class="text-xs text-muted-foreground">
                            <span class="font-medium text-foreground"
                                >+{{ sales.new_this_month }}</span
                            >
                            baru · {{ sales.active_clients }} aktif
                        </span>
                    </li>
                </ol>
            </div>

            <div
                class="rounded-xl border border-sidebar-border/70 bg-card dark:border-sidebar-border"
            >
                <h3
                    class="border-b border-sidebar-border/70 px-4 py-3 text-sm font-medium dark:border-sidebar-border"
                >
                    Beban Kerja Teknisi
                </h3>
                <p
                    v-if="people.teknisi_load.length === 0"
                    class="px-4 py-3 text-sm text-muted-foreground"
                >
                    Belum ada data teknisi.
                </p>
                <ul v-else class="flex flex-col gap-3 px-4 py-3">
                    <li
                        v-for="teknisi in people.teknisi_load"
                        :key="teknisi.id"
                        class="grid gap-1 text-sm"
                    >
                        <div class="flex items-center justify-between gap-3">
                            <span class="truncate font-medium">{{
                                teknisi.name
                            }}</span>
                            <span class="text-xs text-muted-foreground">
                                <span class="font-medium text-foreground">{{
                                    teknisi.open
                                }}</span>
                                WO terbuka ·
                                {{ teknisi.completed_this_month }} selesai bulan
                                ini
                            </span>
                        </div>
                        <div class="h-1.5 w-full rounded-full bg-muted">
                            <div
                                class="h-full rounded-full bg-[#2a78d6] dark:bg-[#3987e5]"
                                :style="{
                                    width: `${(teknisi.open / busiestLoad) * 100}%`,
                                }"
                            />
                        </div>
                    </li>
                </ul>
            </div>
        </div>
    </div>
</template>
