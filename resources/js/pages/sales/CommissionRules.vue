<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { CornerDownRight, Pencil, TriangleAlert } from '@lucide/vue';
import { computed, ref } from 'vue';
import SalesCommissionRuleController from '@/actions/App/Http/Controllers/SalesCommissionRuleController';
import ConfirmPasswordDialog from '@/components/ConfirmPasswordDialog.vue';
import DataTable from '@/components/data-view/DataTable.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { usePasswordConfirmation } from '@/composables/usePasswordConfirmation';
import { usePermissions } from '@/composables/usePermissions';
import { formatRupiah } from '@/lib/format';
import { groupSalesByKepala } from '@/lib/sales-hierarchy';
import { commissionRules as index } from '@/routes/sales';

/** What this sales earns on their own clients. */
type CommissionRule = {
    id: number;
    sales_id: number;
    type: 'self';
    first_join_amount: number;
    monthly_amount: number;
    monthly_from_second_payment: boolean;
};

type Sales = {
    id: number;
    parent_sales_id: number | null;
    name: string;
    status: 'active' | 'inactive';
    parent_sales: { id: number; name: string } | null;
    commission_rules: CommissionRule[];
};

const props = defineProps<{
    sales: Sales[];
    /** The viewer's own sales id, or null for whoever manages every sales. */
    ownSalesId: number | null;
}>();

/** Kepala as rows, their referrals as sub-rows under them. */
const hierarchy = computed(() => groupSalesByKepala(props.sales));

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Aturan Komisi', href: index() }],
    },
});

const { can } = usePermissions();

/** May manage every sales' commission rules, including "Self". */
const isAdmin = computed(() => can('commission_rules.manage_all'));

function ruleFor(sale: Sales): CommissionRule | null {
    return sale.commission_rules.find((r) => r.type === 'self') ?? null;
}

const salesById = computed(
    () => new Map(props.sales.map((sale) => [sale.id, sale])),
);

/** The kepala's own rule, when the kepala is on this page. */
function kepalaRuleOf(sale: Sales): CommissionRule | null | undefined {
    const kepala =
        sale.parent_sales_id !== null
            ? salesById.value.get(sale.parent_sales_id)
            : undefined;

    return kepala ? ruleFor(kepala) : undefined;
}

type RateLike = {
    first_join_amount: number;
    monthly_amount: number;
    monthly_from_second_payment: boolean;
};

function monthlyOn(rule: RateLike | null, isFirstPayment: boolean): number {
    if (!rule || (isFirstPayment && rule.monthly_from_second_payment)) {
        return 0;
    }

    return Number(rule.monthly_amount);
}

/**
 * The kepala's share of a referral's client: the kepala's own rate minus
 * the referral's, never below zero (mirrors KepalaCommissionShare).
 */
function kepalaShare(kepala: RateLike | null, referral: RateLike | null) {
    const minus = (a: number, b: number) => Math.max(0, a - b);

    return {
        firstJoin: minus(
            Number(kepala?.first_join_amount ?? 0),
            Number(referral?.first_join_amount ?? 0),
        ),
        monthly: minus(monthlyOn(kepala, false), monthlyOn(referral, false)),
        firstPaymentMonthly: minus(
            monthlyOn(kepala, true),
            monthlyOn(referral, true),
        ),
    };
}

function shareOf(sale: Sales) {
    const kepalaRule = kepalaRuleOf(sale);

    return kepalaRule === undefined
        ? null
        : kepalaShare(kepalaRule, ruleFor(sale));
}

function isReferral(sale: Sales): boolean {
    return sale.parent_sales_id !== null;
}

/** Earns nothing on their own clients: the case that's easy to miss. */
function earnsNothing(sale: Sales): boolean {
    const self = ruleFor(sale);

    return (
        !self ||
        (Number(self.first_join_amount) === 0 &&
            Number(self.monthly_amount) === 0)
    );
}

/**
 * Admins edit every row; a kepala edits only their own referrals' rates
 * (mirrors UpsertSalesCommissionRuleRequest::authorize).
 */
function canEdit(sale: Sales): boolean {
    if (!can('commission_rules.update')) {
        return false;
    }

    return (
        isAdmin.value ||
        (props.ownSalesId !== null && sale.parent_sales_id === props.ownSalesId)
    );
}

const isDialogOpen = ref(false);
const editing = ref<Sales | null>(null);
const selfFirstJoin = ref('0');
const selfMonthly = ref('0');
const selfMonthlyFromSecond = ref(false);

const calcMode = ref<'nominal' | 'persen'>('nominal');
const basisRp = ref('0');
const selfFirstJoinPercent = ref('0');
const selfMonthlyPercent = ref('0');

function percentOf(percent: string): number {
    const basis = Number(basisRp.value) || 0;
    const pct = Number(percent) || 0;

    return Math.round(((basis * pct) / 100) * 100) / 100;
}

function effective(nominal: string, percent: string): number {
    return calcMode.value === 'persen'
        ? percentOf(percent)
        : Number(nominal) || 0;
}

const effectiveSelfFirstJoin = computed(() =>
    effective(selfFirstJoin.value, selfFirstJoinPercent.value),
);
const effectiveSelfMonthly = computed(() =>
    effective(selfMonthly.value, selfMonthlyPercent.value),
);
const editingIsReferral = computed(
    () => !!editing.value && isReferral(editing.value),
);

/** The kepala's rule while editing one of their referrals. */
const editingKepalaRule = computed(() =>
    editing.value ? kepalaRuleOf(editing.value) : undefined,
);

/** Live split while the referral's rate is being typed in. */
const editingShare = computed(() =>
    editingKepalaRule.value === undefined
        ? null
        : kepalaShare(editingKepalaRule.value, {
              first_join_amount: effectiveSelfFirstJoin.value,
              monthly_amount: effectiveSelfMonthly.value,
              monthly_from_second_payment: selfMonthlyFromSecond.value,
          }),
);

/** A referral's rate comes out of their kepala's own, so it caps it. */
const rateCap = computed(() =>
    editingKepalaRule.value !== undefined
        ? {
              firstJoin: Number(
                  editingKepalaRule.value?.first_join_amount ?? 0,
              ),
              monthly: Number(editingKepalaRule.value?.monthly_amount ?? 0),
          }
        : null,
);

const formAction = computed(() =>
    editing.value
        ? SalesCommissionRuleController.upsert.form({ sale: editing.value.id })
        : null,
);

const columns = [
    { key: 'name', label: 'Sales' },
    { key: 'self_first_join', label: 'Self · First Join' },
    { key: 'self_monthly', label: 'Self · Bulanan' },
];

const {
    isDialogOpen: isConfirmOpen,
    withConfirmedPassword,
    handleConfirmed,
} = usePasswordConfirmation();

function requestEdit(sale: Sales) {
    withConfirmedPassword(() => openEdit(sale));
}

function openEdit(sale: Sales) {
    editing.value = sale;
    selfFirstJoin.value = String(ruleFor(sale)?.first_join_amount ?? 0);
    selfMonthly.value = String(ruleFor(sale)?.monthly_amount ?? 0);
    selfMonthlyFromSecond.value =
        ruleFor(sale)?.monthly_from_second_payment ?? false;

    calcMode.value = 'nominal';
    basisRp.value = '0';
    selfFirstJoinPercent.value = '0';
    selfMonthlyPercent.value = '0';

    isDialogOpen.value = true;
}
</script>

<template>
    <Head title="Aturan Komisi" />

    <div class="flex flex-col gap-6 p-4">
        <div>
            <h1 class="text-lg font-semibold">Aturan Komisi</h1>
            <p class="text-sm text-muted-foreground">
                <strong>Self</strong>: komisi sales itu sendiri dari client yang
                ia closing. Untuk referral, angka ini bagian yang diberikan
                kepalanya — diambil dari komisi kepala (tidak boleh melebihi),
                sisanya otomatis jadi pendapatan pasif kepala. Semua aturan
                berlaku untuk pembayaran berikutnya; komisi yang sudah tercatat
                tidak berubah.
            </p>
        </div>

        <DataTable
            :columns="columns"
            :rows="hierarchy.roots"
            :child-rows="hierarchy.referralsOf"
            default-expanded
            :search-value="(row) => row.name"
            :row-key="(row) => row.id"
        >
            <template #cell-name="{ row }">
                <span class="inline-flex flex-wrap items-center gap-1.5">
                    {{ row.name }}
                    <Badge
                        v-if="earnsNothing(row)"
                        variant="outline"
                        class="border-amber-500/50 bg-amber-500/10 text-amber-700 dark:text-amber-300"
                        title="Self Rp 0: sales ini tidak dapat komisi dari client-nya"
                    >
                        <TriangleAlert class="size-3" />
                        Tanpa komisi
                    </Badge>
                </span>
                <span
                    v-if="shareOf(row)"
                    class="mt-0.5 flex items-center gap-1 text-xs text-muted-foreground"
                >
                    <CornerDownRight class="size-3 shrink-0" />
                    {{ row.parent_sales?.name }} dapat
                    {{ formatRupiah(shareOf(row)!.firstJoin) }} +
                    {{ formatRupiah(shareOf(row)!.monthly) }}/bln
                    <template
                        v-if="
                            shareOf(row)!.firstPaymentMonthly !==
                            shareOf(row)!.monthly
                        "
                    >
                        (bayar ke-1:
                        {{ formatRupiah(shareOf(row)!.firstPaymentMonthly) }})
                    </template>
                </span>
            </template>
            <template #cell-self_first_join="{ row }">
                {{ formatRupiah(ruleFor(row)?.first_join_amount ?? 0) }}
            </template>
            <template #cell-self_monthly="{ row }">
                <div class="flex flex-col items-start gap-1">
                    <span>{{
                        formatRupiah(ruleFor(row)?.monthly_amount ?? 0)
                    }}</span>
                    <Badge
                        v-if="ruleFor(row)?.monthly_from_second_payment"
                        variant="outline"
                        >Mulai bayar ke-2</Badge
                    >
                </div>
            </template>
            <template #actions="{ row }">
                <div class="flex justify-end gap-1">
                    <Button
                        v-if="canEdit(row)"
                        variant="ghost"
                        size="icon-sm"
                        @click="requestEdit(row)"
                    >
                        <Pencil class="size-4" />
                    </Button>
                </div>
            </template>
        </DataTable>

        <Dialog v-model:open="isDialogOpen">
            <DialogContent
                v-if="editing && formAction"
                class="max-h-[90vh] overflow-y-auto sm:max-w-lg"
            >
                <Form
                    v-bind="formAction"
                    @success="isDialogOpen = false"
                    v-slot="{ errors, processing }"
                    class="space-y-4"
                >
                    <DialogHeader>
                        <DialogTitle
                            >Aturan Komisi — {{ editing.name }}</DialogTitle
                        >
                        <DialogDescription v-if="editingIsReferral">
                            Referral dari
                            <strong>{{ editing.parent_sales?.name }}</strong
                            >. Berlaku untuk pembayaran berikutnya.
                        </DialogDescription>
                        <DialogDescription v-else>
                            Berlaku untuk pembayaran berikutnya.
                        </DialogDescription>
                    </DialogHeader>

                    <div class="grid gap-2">
                        <Label>Cara Isi Nominal</Label>
                        <Select v-model="calcMode">
                            <SelectTrigger>
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="nominal"
                                    >Nominal Tetap (Rp)</SelectItem
                                >
                                <SelectItem value="persen"
                                    >Persentase dari Basis</SelectItem
                                >
                            </SelectContent>
                        </Select>
                        <p class="text-xs text-muted-foreground">
                            Yang tersimpan tetap nominal Rupiah — mode
                            persentase cuma cara hitungnya saja.
                        </p>
                    </div>

                    <div v-if="calcMode === 'persen'" class="grid gap-2">
                        <Label for="basis-rp">Basis Perhitungan (Rp)</Label>
                        <Input
                            id="basis-rp"
                            v-model="basisRp"
                            type="number"
                            min="0"
                            placeholder="mis. harga paket acuan"
                        />
                    </div>

                    <div class="grid gap-2">
                        <p class="text-sm font-medium">
                            <template v-if="editingIsReferral">
                                Bagian {{ editing.name }} — diambil dari komisi
                                {{ editing.parent_sales?.name }}
                            </template>
                            <template v-else>
                                Self — komisi {{ editing.name }}
                            </template>
                        </p>
                        <div class="grid grid-cols-2 gap-4">
                            <div class="grid gap-2">
                                <Label for="self-first-join">
                                    First Join
                                    {{ calcMode === 'persen' ? '(%)' : '(Rp)' }}
                                </Label>
                                <Input
                                    v-if="calcMode === 'nominal'"
                                    id="self-first-join"
                                    type="number"
                                    min="0"
                                    :max="rateCap?.firstJoin"
                                    v-model="selfFirstJoin"
                                    required
                                />
                                <template v-else>
                                    <Input
                                        id="self-first-join"
                                        type="number"
                                        min="0"
                                        max="100"
                                        v-model="selfFirstJoinPercent"
                                        required
                                    />
                                    <p class="text-xs text-muted-foreground">
                                        =
                                        {{
                                            formatRupiah(effectiveSelfFirstJoin)
                                        }}
                                    </p>
                                </template>
                                <p
                                    v-if="rateCap"
                                    class="text-xs text-muted-foreground"
                                >
                                    Maks. {{ formatRupiah(rateCap.firstJoin) }}
                                </p>
                                <InputError
                                    :message="errors.self_first_join_amount"
                                />
                            </div>
                            <div class="grid gap-2">
                                <Label for="self-monthly">
                                    Bulanan
                                    {{ calcMode === 'persen' ? '(%)' : '(Rp)' }}
                                </Label>
                                <Input
                                    v-if="calcMode === 'nominal'"
                                    id="self-monthly"
                                    type="number"
                                    min="0"
                                    :max="rateCap?.monthly"
                                    v-model="selfMonthly"
                                    required
                                />
                                <template v-else>
                                    <Input
                                        id="self-monthly"
                                        type="number"
                                        min="0"
                                        max="100"
                                        v-model="selfMonthlyPercent"
                                        required
                                    />
                                    <p class="text-xs text-muted-foreground">
                                        =
                                        {{ formatRupiah(effectiveSelfMonthly) }}
                                    </p>
                                </template>
                                <p
                                    v-if="rateCap"
                                    class="text-xs text-muted-foreground"
                                >
                                    Maks. {{ formatRupiah(rateCap.monthly) }}
                                </p>
                                <InputError
                                    :message="errors.self_monthly_amount"
                                />
                            </div>
                        </div>
                        <input
                            type="hidden"
                            name="self_first_join_amount"
                            :value="effectiveSelfFirstJoin"
                        />
                        <input
                            type="hidden"
                            name="self_monthly_amount"
                            :value="effectiveSelfMonthly"
                        />
                        <Label
                            for="self-monthly-from-second"
                            class="flex items-start gap-3 font-normal"
                        >
                            <Checkbox
                                id="self-monthly-from-second"
                                :model-value="selfMonthlyFromSecond"
                                @update:model-value="
                                    (v) => (selfMonthlyFromSecond = v === true)
                                "
                            />
                            <span class="grid gap-1">
                                <span
                                    >Komisi bulanan mulai dari pembayaran
                                    ke-2</span
                                >
                                <span class="text-xs text-muted-foreground">
                                    Pembayaran pertama client hanya memberi
                                    komisi First Join.
                                </span>
                            </span>
                        </Label>
                        <input
                            type="hidden"
                            name="self_monthly_from_second_payment"
                            :value="selfMonthlyFromSecond ? 1 : 0"
                        />
                    </div>
                    <!-- Live split of each client of this referral. -->
                    <div
                        v-if="editingShare && editingKepalaRule !== undefined"
                        class="rounded-md border bg-muted/30 p-3 text-xs"
                    >
                        <p class="mb-1.5 font-medium">
                            Pembagian per client {{ editing.name }}
                        </p>
                        <div
                            class="grid grid-cols-[1fr_auto_auto] gap-x-4 gap-y-1 tabular-nums"
                        >
                            <span></span>
                            <span class="text-muted-foreground"
                                >First Join</span
                            >
                            <span class="text-muted-foreground">Bulanan</span>
                            <span>Komisi {{ editing.parent_sales?.name }}</span>
                            <span>{{
                                formatRupiah(
                                    Number(
                                        editingKepalaRule?.first_join_amount ??
                                            0,
                                    ),
                                )
                            }}</span>
                            <span>{{
                                formatRupiah(
                                    Number(
                                        editingKepalaRule?.monthly_amount ?? 0,
                                    ),
                                )
                            }}</span>
                            <span>− Bagian {{ editing.name }}</span>
                            <span>{{
                                formatRupiah(effectiveSelfFirstJoin)
                            }}</span>
                            <span>{{
                                formatRupiah(effectiveSelfMonthly)
                            }}</span>
                            <span class="font-medium"
                                >Pasif {{ editing.parent_sales?.name }}</span
                            >
                            <span class="font-medium">{{
                                formatRupiah(editingShare.firstJoin)
                            }}</span>
                            <span class="font-medium">{{
                                formatRupiah(editingShare.monthly)
                            }}</span>
                        </div>
                        <p
                            v-if="
                                editingShare.firstPaymentMonthly !==
                                editingShare.monthly
                            "
                            class="mt-1.5 text-muted-foreground"
                        >
                            Pembayaran ke-1: bulanan
                            {{ editing.parent_sales?.name }}
                            {{
                                formatRupiah(editingShare.firstPaymentMonthly)
                            }}.
                        </p>
                    </div>

                    <p
                        v-if="
                            effectiveSelfFirstJoin === 0 &&
                            effectiveSelfMonthly === 0
                        "
                        class="flex items-start gap-1.5 rounded-md border border-amber-500/40 bg-amber-500/10 px-3 py-2 text-xs"
                    >
                        <TriangleAlert class="mt-0.5 size-3.5 shrink-0" />
                        Self Rp 0: {{ editing.name }} tidak akan dapat komisi
                        dari client-nya.
                    </p>

                    <DialogFooter>
                        <DialogClose as-child>
                            <Button variant="secondary" type="button"
                                >Batal</Button
                            >
                        </DialogClose>
                        <Button type="submit" :disabled="processing">
                            <Spinner v-if="processing" />
                            Simpan
                        </Button>
                    </DialogFooter>
                </Form>
            </DialogContent>
        </Dialog>

        <ConfirmPasswordDialog
            v-model:open="isConfirmOpen"
            @confirmed="handleConfirmed"
        />
    </div>
</template>
