<script lang="ts">
export type CostBasis = {
    pooled: boolean;
    shared: {
        average: number;
        total: number;
        months: string[];
        clients: number;
        share: number;
    };
    sources: {
        name: string;
        cost_type: 'fixed' | 'per_ip';
        cost: number;
        clients: number;
    }[];
};
</script>

<script setup lang="ts">
import { TabsContent, TabsList, TabsRoot, TabsTrigger } from 'reka-ui';
import { computed } from 'vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { formatPeriod, formatRupiah } from '@/lib/format';

const props = defineProps<{
    packageRow: {
        package: string;
        clients: number;
        monthly_price: number;
        monthly_profit: number;
        investment: number;
        payback_months: number | null;
    } | null;
    clients: {
        name: string;
        package: string | null;
        bandwidth_source: string | null;
        bandwidth_cost: number;
        overhead: number;
        monthly_profit: number;
    }[];
    materials: {
        id: number;
        name: string;
        unit_cost: number;
        quantity_per_client: number;
        is_active: boolean;
    }[];
    costBasis: CostBasis;
}>();

const emit = defineEmits<{ close: [] }>();

const number = (value: number) => value.toLocaleString('id-ID');

/** Clients of this package that carry the same cost, so share the same profit. */
const groups = computed(() => {
    const row = props.packageRow;

    if (!row) {
        return [];
    }

    const members = props.clients.filter(
        (c) => (c.package ?? 'Tanpa paket') === row.package,
    );

    return [...new Set(members.map((c) => c.bandwidth_source))].map((name) => {
        const inGroup = members.filter((c) => c.bandwidth_source === name);

        return {
            name,
            source: props.costBasis.sources.find((s) => s.name === name),
            count: inGroup.length,
            names: inGroup.map((c) => c.name),
            bandwidth: inGroup[0].bandwidth_cost,
            overhead: inGroup[0].overhead,
            profit: inGroup[0].monthly_profit,
        };
    });
});

const activeMaterials = computed(() =>
    props.materials.filter((m) => m.is_active),
);

const kitCost = computed(() =>
    activeMaterials.value.reduce(
        (sum, m) => sum + m.unit_cost * m.quantity_per_client,
        0,
    ),
);

/** Average per client of the expenses booked against individual clients. */
const extraCost = computed(() =>
    Math.round((props.packageRow?.investment ?? 0) - kitCost.value),
);

const sharedLabel = computed(() =>
    props.costBasis.pooled ? 'bandwidth + pajak' : 'pajak',
);

const sharedMonths = computed(() =>
    props.costBasis.shared.months
        .map((value) => {
            const [year, month] = value.split('-').map(Number);

            return formatPeriod(month, year);
        })
        .join(', '),
);

/** Each operator keeps one colour everywhere, so a sum can be read at a glance. */
const operatorStyles: Record<string, string> = {
    '+': 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-400',
    '−': 'bg-red-500/15 text-red-700 dark:text-red-400',
    '×': 'bg-sky-500/15 text-sky-700 dark:text-sky-400',
    '÷': 'bg-amber-500/15 text-amber-700 dark:text-amber-400',
    '=': 'bg-foreground text-background',
};

const operatorClass =
    'inline-flex size-5 items-center justify-center rounded text-base leading-none font-bold';

/** Splits text on "×" and "÷" so the signs inside a sentence are coloured too. */
const parts = (text: string) => text.split(/([×÷])/);

type Line = {
    label: string;
    value: string;
    operator?: '−' | '÷' | '+';
    hint?: string;
};

/** One calculation, laid out like a receipt: lines, a rule, then the result. */
type Receipt = {
    title?: string;
    note?: string;
    warning?: string;
    lines: Line[];
    result: Line;
};

const sections = computed<
    { tab: string; question: string; source?: string; receipts: Receipt[] }[]
>(() => {
    const row = props.packageRow;

    if (!row) {
        return [];
    }

    const { shared, pooled } = props.costBasis;
    const rupiah = formatRupiah;
    const label = sharedLabel.value;

    const sharedReceipt: Receipt = {
        title: `Bagian ${label} tiap client`,
        note: shared.months.length
            ? `Dari Finance → Operasional, ${sharedMonths.value}`
            : `Belum ada catatan ${label} di 3 bulan terakhir.`,
        lines: shared.months.length
            ? [
                  { label: `Total ${label}`, value: rupiah(shared.total) },
                  {
                      label: 'Jumlah bulan',
                      value: number(shared.months.length),
                      operator: '÷',
                  },
                  {
                      label: 'Jumlah semua client',
                      value: number(shared.clients),
                      operator: '÷',
                  },
              ]
            : [],
        result: { label: `${label} per client`, value: rupiah(shared.share) },
    };

    const profitReceipts = groups.value.map((group): Receipt => {
        const lines: Line[] = [
            {
                label: 'Harga paket',
                hint: 'Dari Pricelist',
                value: rupiah(row.monthly_price),
            },
        ];

        if (!pooled) {
            lines.push({
                label: 'Bandwidth',
                operator: '−',
                value: rupiah(group.bandwidth),
                hint:
                    group.source?.cost_type === 'fixed'
                        ? `Tagihan ${group.source.name} ${rupiah(group.source.cost)} ÷ ${group.source.clients} client`
                        : group.source
                          ? `Harga per IP ${group.source.name}`
                          : 'Tidak kena biaya bandwidth',
            });
        }

        lines.push({
            label: `Bagian ${label}`,
            operator: '−',
            value: rupiah(shared.share),
        });

        return {
            title: pooled
                ? `${group.count} client`
                : `${group.count} client ${group.name ? `pakai ${group.name}` : 'tanpa sumber BW'}`,
            warning:
                !pooled && !group.name
                    ? `IP di luar range sumber BW: ${group.names.join(', ')}`
                    : undefined,
            lines,
            result: { label: 'Untung per client', value: rupiah(group.profit) },
        };
    });

    const averageReceipt: Receipt = {
        note:
            groups.value.length > 1
                ? 'Untung semua client dijumlah, lalu dibagi jumlah client.'
                : 'Semua client biayanya sama.',
        lines:
            groups.value.length > 1
                ? [
                      ...groups.value.map((group, index): Line => ({
                          label: `${group.count} client × ${rupiah(group.profit)}`,
                          value: rupiah(group.count * group.profit),
                          operator: index ? '+' : undefined,
                      })),
                      {
                          label: 'Jumlah client paket ini',
                          value: number(row.clients),
                          operator: '÷',
                      },
                  ]
                : [],
        result: {
            label: 'Untung/bulan di tabel',
            value: rupiah(row.monthly_profit),
        },
    };

    const capitalReceipt: Receipt = {
        lines: [
            ...activeMaterials.value.map((material, index): Line => ({
                label: material.name,
                hint: `${rupiah(material.unit_cost)} × ${number(material.quantity_per_client)}`,
                value: rupiah(
                    material.unit_cost * material.quantity_per_client,
                ),
                operator: index ? '+' : undefined,
            })),
            ...(extraCost.value > 0
                ? [
                      {
                          label: 'Pengeluaran khusus client (rata-rata)',
                          value: rupiah(extraCost.value),
                          operator: '+' as const,
                      },
                  ]
                : []),
        ],
        result: { label: 'Modal per client', value: rupiah(row.investment) },
    };

    const paybackReceipt: Receipt = {
        note:
            row.payback_months === null
                ? 'Untung per bulan nol atau minus.'
                : undefined,
        lines:
            row.payback_months === null
                ? []
                : [
                      { label: 'Modal', value: rupiah(row.investment) },
                      {
                          label: 'Untung/bulan',
                          value: rupiah(row.monthly_profit),
                          operator: '÷',
                      },
                  ],
        result: {
            label: 'Balik modal',
            value:
                row.payback_months === null
                    ? 'Tidak balik modal'
                    : `${number(row.payback_months)} bulan`,
        },
    };

    return [
        {
            tab: 'Untung per client',
            question: 'Berapa sisa uang dari satu client tiap bulan?',
            receipts: [sharedReceipt, ...profitReceipts],
        },
        {
            tab: 'Untung/bulan',
            question: 'Dari mana angka Untung/bulan di tabel?',
            receipts: [averageReceipt],
        },
        {
            tab: 'Modal',
            question: 'Berapa uang yang keluar untuk memasang satu client?',
            source: 'Dari Daftar Material di halaman ini',
            receipts: [capitalReceipt],
        },
        {
            tab: 'Balik modal',
            question: 'Berapa bulan sampai modal kembali?',
            receipts: [paybackReceipt],
        },
    ];
});
</script>

<template>
    <Dialog :open="packageRow !== null" @update:open="emit('close')">
        <DialogContent
            v-if="packageRow"
            class="flex max-h-[90dvh] flex-col overflow-hidden sm:max-w-2xl"
        >
            <DialogHeader>
                <DialogTitle
                    >Rincian paket {{ packageRow.package }}</DialogTitle
                >
                <DialogDescription>
                    {{ packageRow.clients }} client. Angka dibulatkan, bisa
                    selisih beberapa rupiah.
                </DialogDescription>
            </DialogHeader>

            <TabsRoot
                :default-value="sections[0].tab"
                class="flex min-h-0 flex-col gap-4"
            >
                <TabsList
                    aria-label="Angka yang dijelaskan"
                    class="flex shrink-0 flex-wrap gap-1 rounded-lg bg-muted p-1"
                >
                    <TabsTrigger
                        v-for="section in sections"
                        :key="section.tab"
                        :value="section.tab"
                        class="rounded-md px-3 py-1.5 text-sm text-muted-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none data-[state=active]:bg-background data-[state=active]:font-medium data-[state=active]:text-foreground data-[state=active]:shadow-sm"
                    >
                        {{ section.tab }}
                    </TabsTrigger>
                </TabsList>

                <TabsContent
                    v-for="section in sections"
                    :key="section.tab"
                    :value="section.tab"
                    class="min-h-0 space-y-4 overflow-y-auto"
                >
                    <div>
                        <p class="font-medium">{{ section.question }}</p>
                        <p
                            v-if="section.source"
                            class="text-xs text-muted-foreground"
                        >
                            {{ section.source }}
                        </p>
                    </div>

                    <div
                        v-for="(receipt, i) in section.receipts"
                        :key="i"
                        class="rounded-lg border text-sm"
                    >
                        <div
                            v-if="
                                receipt.title || receipt.note || receipt.warning
                            "
                            class="space-y-0.5 border-b px-3 py-2"
                        >
                            <p v-if="receipt.title" class="font-medium">
                                {{ receipt.title }}
                            </p>
                            <p
                                v-if="receipt.note"
                                class="text-xs text-muted-foreground"
                            >
                                {{ receipt.note }}
                            </p>
                            <p
                                v-if="receipt.warning"
                                class="text-xs text-amber-600 dark:text-amber-400"
                            >
                                {{ receipt.warning }}
                            </p>
                        </div>

                        <ul v-if="receipt.lines.length" class="space-y-1.5 p-3">
                            <li
                                v-for="line in receipt.lines"
                                :key="line.label"
                                class="grid grid-cols-[1.25rem_1fr_auto] gap-x-2"
                            >
                                <span>
                                    <span
                                        v-if="line.operator"
                                        :class="[
                                            operatorClass,
                                            operatorStyles[line.operator],
                                        ]"
                                    >
                                        {{ line.operator }}
                                    </span>
                                </span>
                                <span>
                                    <template
                                        v-for="(part, n) in parts(line.label)"
                                        :key="n"
                                    >
                                        <span
                                            v-if="part === '×' || part === '÷'"
                                            :class="[
                                                operatorClass,
                                                operatorStyles[part],
                                            ]"
                                            >{{ part }}</span
                                        >
                                        <template v-else>{{ part }}</template>
                                    </template>
                                    <span
                                        v-if="line.hint"
                                        class="block text-xs text-muted-foreground"
                                    >
                                        <template
                                            v-for="(part, n) in parts(
                                                line.hint,
                                            )"
                                            :key="n"
                                        >
                                            <span
                                                v-if="
                                                    part === '×' || part === '÷'
                                                "
                                                :class="[
                                                    operatorClass,
                                                    operatorStyles[part],
                                                ]"
                                                >{{ part }}</span
                                            >
                                            <template v-else>{{
                                                part
                                            }}</template>
                                        </template>
                                    </span>
                                </span>
                                <span class="text-right tabular-nums">
                                    {{ line.value }}
                                </span>
                            </li>
                        </ul>

                        <p
                            class="grid grid-cols-[1.25rem_1fr_auto] gap-x-2 bg-muted/50 px-3 py-2 font-semibold"
                            :class="{ 'border-t': receipt.lines.length }"
                        >
                            <span :class="[operatorClass, operatorStyles['=']]">
                                =
                            </span>
                            <span>{{ receipt.result.label }}</span>
                            <span class="text-right tabular-nums">
                                {{ receipt.result.value }}
                            </span>
                        </p>
                    </div>
                </TabsContent>
            </TabsRoot>
        </DialogContent>
    </Dialog>
</template>
