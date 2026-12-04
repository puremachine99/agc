<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    CalendarClock,
    ClipboardCheck,
    HandCoins,
    Undo2,
    UserPlus,
} from '@lucide/vue';
import type { Component } from 'vue';
import type { AttentionItem } from '@/components/dashboard/types';
import { formatRupiah } from '@/lib/format';
import { index as clientsIndex } from '@/routes/clients';
import { index as depositsIndex } from '@/routes/collector/deposits';
import { index as workOrdersIndex } from '@/routes/teknisi/work-orders';
import type { RouteDefinition } from '@/wayfinder';

defineProps<{
    items: AttentionItem[];
}>();

const meta: Record<
    AttentionItem['key'],
    { icon: Component; href: RouteDefinition<'get'> }
> = {
    work_orders_awaiting_approval: {
        icon: ClipboardCheck,
        href: workOrdersIndex(),
    },
    deposits_pending: { icon: HandCoins, href: depositsIndex() },
    cancellations_pending: { icon: Undo2, href: depositsIndex() },
    clients_pending_installation: {
        icon: UserPlus,
        href: clientsIndex({ query: { status: 'pending_installation' } }),
    },
    work_orders_unscheduled: { icon: CalendarClock, href: workOrdersIndex() },
};

const toneClass: Record<AttentionItem['tone'], string> = {
    critical: 'bg-destructive/10 text-destructive',
    warning: 'bg-amber-500/15 text-amber-700 dark:text-amber-400',
    info: 'bg-muted text-muted-foreground',
};
</script>

<template>
    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-5">
        <Link
            v-for="item in items"
            :key="item.key"
            :href="meta[item.key].href"
            class="flex items-center gap-3 rounded-xl border border-sidebar-border/70 bg-card p-3 transition-colors hover:bg-muted/50 dark:border-sidebar-border"
            :class="{ 'opacity-60': item.count === 0 }"
        >
            <span
                class="flex size-9 shrink-0 items-center justify-center rounded-lg"
                :class="item.count > 0 ? toneClass[item.tone] : toneClass.info"
            >
                <component :is="meta[item.key].icon" class="size-4" />
            </span>
            <div class="min-w-0">
                <p class="text-lg leading-tight font-semibold tabular-nums">
                    {{ item.count }}
                </p>
                <p class="text-xs text-muted-foreground">
                    {{ item.label }}
                    <template v-if="item.amount">
                        · {{ formatRupiah(item.amount) }}
                    </template>
                </p>
            </div>
        </Link>
    </div>
</template>
