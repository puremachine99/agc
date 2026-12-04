<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { History, MapPin, MessageCircle } from '@lucide/vue';
import { computed } from 'vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { usePermissions } from '@/composables/usePermissions';
import { formatDate, formatPeriod, formatRupiah } from '@/lib/format';

export type CollectionBill = {
    id: number;
    period_month: number;
    period_year: number;
    amount: number;
    status: 'unpaid' | 'pending' | 'paid' | 'failed';
    due_date: string;
    collect_on: string | null;
    /** "YYYY-MM-DD": the agreed day after a failed visit, else the due date. */
    collection_date: string;
    paid_amount: number | string | null;
    collection_attempts: {
        id: number;
        note: string;
        next_visit_on: string;
        created_at: string;
        collector: { id: number; name: string } | null;
    }[];
    client: {
        name: string;
        phone: string | null;
        address: string | null;
        village: string | null;
        latitude: number | null;
        longitude: number | null;
    };
};

const props = defineProps<{
    invoice: CollectionBill;
    /** "YYYY-MM-DD" by the server's clock. */
    today: string;
}>();

const emit = defineEmits<{
    (e: 'pay'): void;
    (e: 'fail'): void;
    (e: 'detail'): void;
}>();

const page = usePage<{ name: string }>();
const { can } = usePermissions();

function parseDay(date: string): Date {
    const [year, month, day] = date.slice(0, 10).split('-').map(Number);

    return new Date(year, month - 1, day);
}

const isOpen = computed(() => props.invoice.status !== 'paid');

const remaining = computed(() =>
    Math.max(0, props.invoice.amount - Number(props.invoice.paid_amount ?? 0)),
);

/** Whole days from today to the collection date: negative once passed. */
const daysAway = computed(() =>
    Math.round(
        (parseDay(props.invoice.collection_date).getTime() -
            parseDay(props.today).getTime()) /
            86_400_000,
    ),
);

const badge = computed<{
    label: string;
    variant: 'default' | 'secondary' | 'destructive' | 'outline';
}>(() => {
    if (!isOpen.value) {
        return { label: 'Lunas', variant: 'outline' };
    }

    if (daysAway.value < 0) {
        return {
            label: `Telat ${Math.abs(daysAway.value)} hari`,
            variant: 'destructive',
        };
    }

    return daysAway.value === 0
        ? { label: 'Hari ini', variant: 'default' }
        : { label: `H-${daysAway.value}`, variant: 'secondary' };
});

const rescheduled = computed(
    () =>
        props.invoice.collect_on !== null &&
        props.invoice.collection_date !== props.invoice.due_date.slice(0, 10),
);

const latestAttempt = computed(
    () => props.invoice.collection_attempts[0] ?? null,
);

function longDate(date: string): string {
    return new Intl.DateTimeFormat('id-ID', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
    }).format(parseDay(date));
}

/** wa.me link with a polite reminder naming the day of the visit. */
const reminderUrl = computed(() => {
    const digits = props.invoice.client.phone?.replace(/\D/g, '');

    if (!digits || !isOpen.value) {
        return null;
    }

    const phone = digits.startsWith('0') ? `62${digits.slice(1)}` : digits;
    const when =
        daysAway.value <= 0
            ? 'hari ini'
            : `pada ${longDate(props.invoice.collection_date)}`;
    const message = [
        `Halo ${props.invoice.client.name},`,
        '',
        `Kami mengingatkan tagihan internet ${page.props.name} periode ${formatPeriod(props.invoice.period_month, props.invoice.period_year)} sebesar ${formatRupiah(remaining.value)}. Kami akan mampir menagih ${when}.`,
        '',
        'Silakan kabari kami bila sudah membayar. Terima kasih.',
    ].join('\n');

    return `https://wa.me/${phone}?text=${encodeURIComponent(message)}`;
});

const mapUrl = computed(() => {
    const { latitude, longitude } = props.invoice.client;

    return latitude && longitude
        ? `https://www.google.com/maps/search/?api=1&query=${latitude},${longitude}`
        : null;
});
</script>

<template>
    <div
        class="flex flex-col gap-1.5 rounded-xl border border-sidebar-border/70 p-3 dark:border-sidebar-border"
        :class="!isOpen && 'opacity-70'"
    >
        <div class="flex items-start justify-between gap-2">
            <div class="min-w-0">
                <p class="truncate font-medium">{{ invoice.client.name }}</p>
                <p class="truncate text-xs text-muted-foreground">
                    {{ invoice.client.village ?? 'Tanpa desa' }}
                    <template v-if="invoice.client.address">
                        · {{ invoice.client.address }}
                    </template>
                </p>
            </div>
            <Badge :variant="badge.variant" class="shrink-0">
                {{ badge.label }}
            </Badge>
        </div>

        <p class="text-sm">
            <span class="font-semibold tabular-nums">{{
                formatRupiah(isOpen ? remaining : invoice.amount)
            }}</span>
            <span class="text-muted-foreground">
                ·
                {{ formatPeriod(invoice.period_month, invoice.period_year) }} ·
                jatuh tempo {{ formatDate(invoice.due_date) }}
            </span>
        </p>

        <div
            v-if="latestAttempt"
            class="flex gap-1.5 rounded-md bg-muted/60 px-2 py-1.5 text-xs"
        >
            <History class="mt-0.5 size-3.5 shrink-0 text-muted-foreground" />
            <div class="min-w-0">
                <p>“{{ latestAttempt.note }}”</p>
                <p class="text-muted-foreground">
                    Gagal {{ formatDate(latestAttempt.created_at) }}
                    <template v-if="latestAttempt.collector">
                        oleh {{ latestAttempt.collector.name }}
                    </template>
                    <template v-if="rescheduled">
                        · dijadwalkan ulang ke
                        {{ formatDate(invoice.collection_date) }}
                    </template>
                    <template v-if="invoice.collection_attempts.length > 1">
                        · {{ invoice.collection_attempts.length }}× gagal
                    </template>
                </p>
            </div>
        </div>

        <div class="mt-1 flex flex-wrap gap-1.5">
            <Button v-if="reminderUrl" as-child size="sm" variant="outline">
                <a
                    :href="reminderUrl"
                    target="_blank"
                    rel="noopener noreferrer"
                >
                    <MessageCircle class="size-4 text-green-600" />
                    WA
                </a>
            </Button>
            <Button v-if="mapUrl" as-child size="sm" variant="outline">
                <a :href="mapUrl" target="_blank" rel="noopener noreferrer">
                    <MapPin class="size-4" />
                    Peta
                </a>
            </Button>
            <Button size="sm" variant="outline" @click="emit('detail')">
                Detail
            </Button>
            <template v-if="isOpen && can('collector.collect_cash')">
                <Button
                    size="sm"
                    variant="outline"
                    class="ml-auto"
                    @click="emit('fail')"
                >
                    Gagal Tagih
                </Button>
                <Button size="sm" @click="emit('pay')">Terima Bayaran</Button>
            </template>
        </div>
    </div>
</template>
