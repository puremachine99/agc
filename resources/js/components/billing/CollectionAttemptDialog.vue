<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import CollectionAttemptController from '@/actions/App/Http/Controllers/Billing/CollectionAttemptController';
import DateInput from '@/components/DateInput.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { formatPeriod, formatRupiah } from '@/lib/format';

type AttemptTarget = {
    id: number;
    period_month: number;
    period_year: number;
    client: { name: string };
};

const open = defineModel<boolean>('open', { required: true });

const props = defineProps<{
    invoice: AttemptTarget | null;
    /** What is still owed on it. */
    remaining: number;
    /** "YYYY-MM-DD", from the server so the quick picks match its calendar. */
    today: string;
}>();

/** Reasons collectors give most, one tap to fill in. */
const commonReasons = [
    'Tidak ada di rumah',
    'Belum ada uang',
    'Minta ditagih setelah gajian',
    'Rumah tutup',
    'Bayar bulan depan sekalian',
];

const note = ref('');
const nextVisitOn = ref('');
const processing = ref(false);
const errors = ref<{ note?: string; next_visit_on?: string }>({});

function parseDay(date: string): Date {
    const [year, month, day] = date.split('-').map(Number);

    return new Date(year, month - 1, day);
}

function toDay(date: Date): string {
    return [
        date.getFullYear(),
        String(date.getMonth() + 1).padStart(2, '0'),
        String(date.getDate()).padStart(2, '0'),
    ].join('-');
}

function addDays(days: number): string {
    const date = parseDay(props.today);
    date.setDate(date.getDate() + days);

    return toDay(date);
}

/** Same day next month, or that month's last day when it is shorter. */
function nextMonth(): string {
    const today = parseDay(props.today);
    const lastDay = new Date(
        today.getFullYear(),
        today.getMonth() + 2,
        0,
    ).getDate();

    return toDay(
        new Date(
            today.getFullYear(),
            today.getMonth() + 1,
            Math.min(today.getDate(), lastDay),
        ),
    );
}

const quickDates = computed(() => [
    { label: 'Besok', value: addDays(1) },
    { label: '3 hari lagi', value: addDays(3) },
    { label: '1 minggu lagi', value: addDays(7) },
    { label: 'Bulan depan', value: nextMonth() },
]);

const nextVisitLabel = computed(() =>
    nextVisitOn.value
        ? new Intl.DateTimeFormat('id-ID', {
              weekday: 'long',
              day: 'numeric',
              month: 'long',
              year: 'numeric',
          }).format(parseDay(nextVisitOn.value))
        : null,
);

watch(open, (isOpen) => {
    if (isOpen) {
        note.value = '';
        nextVisitOn.value = addDays(3);
        errors.value = {};
    }
});

function useReason(reason: string) {
    note.value =
        note.value.trim() === '' ? reason : `${note.value.trim()}. ${reason}`;
}

function submit() {
    if (!props.invoice) {
        return;
    }

    processing.value = true;

    router.post(
        CollectionAttemptController.store.url(props.invoice.id),
        { note: note.value, next_visit_on: nextVisitOn.value },
        {
            preserveScroll: true,
            onError: (formErrors) => {
                errors.value = formErrors;
            },
            onSuccess: () => {
                open.value = false;
            },
            onFinish: () => {
                processing.value = false;
            },
        },
    );
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-lg">
            <template v-if="invoice">
                <DialogHeader>
                    <DialogTitle>Penagihan Gagal</DialogTitle>
                    <DialogDescription>
                        {{ invoice.client.name }} ·
                        {{
                            formatPeriod(
                                invoice.period_month,
                                invoice.period_year,
                            )
                        }}
                        · sisa {{ formatRupiah(remaining) }}. Catat alasannya
                        lalu pilih kapan ditagih lagi sesuai kesepakatan.
                    </DialogDescription>
                </DialogHeader>

                <form class="space-y-4" @submit.prevent="submit">
                    <div class="grid gap-2">
                        <Label for="attempt-note">Keterangan</Label>
                        <div class="flex flex-wrap gap-1.5">
                            <Button
                                v-for="reason in commonReasons"
                                :key="reason"
                                type="button"
                                size="sm"
                                variant="outline"
                                class="h-7 text-xs"
                                @click="useReason(reason)"
                            >
                                {{ reason }}
                            </Button>
                        </div>
                        <textarea
                            id="attempt-note"
                            v-model="note"
                            rows="3"
                            required
                            maxlength="1000"
                            placeholder="mis. Pelanggan minta ditagih tanggal 5 setelah gajian"
                            class="flex w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm"
                        ></textarea>
                        <p v-if="errors.note" class="text-sm text-destructive">
                            {{ errors.note }}
                        </p>
                    </div>

                    <div class="grid gap-2">
                        <Label for="attempt-next-visit">Tagih lagi</Label>
                        <div class="flex flex-wrap gap-1.5">
                            <Button
                                v-for="option in quickDates"
                                :key="option.label"
                                type="button"
                                size="sm"
                                :variant="
                                    nextVisitOn === option.value
                                        ? 'default'
                                        : 'outline'
                                "
                                class="h-7 text-xs"
                                @click="nextVisitOn = option.value"
                            >
                                {{ option.label }}
                            </Button>
                        </div>
                        <DateInput
                            id="attempt-next-visit"
                            v-model="nextVisitOn"
                            required
                        />
                        <p
                            v-if="nextVisitLabel"
                            class="text-xs text-muted-foreground"
                        >
                            Muncul lagi di jadwal pada
                            <strong class="text-foreground">{{
                                nextVisitLabel
                            }}</strong
                            >.
                        </p>
                        <p
                            v-if="errors.next_visit_on"
                            class="text-sm text-destructive"
                        >
                            {{ errors.next_visit_on }}
                        </p>
                    </div>

                    <DialogFooter>
                        <DialogClose as-child>
                            <Button type="button" variant="outline">
                                Batal
                            </Button>
                        </DialogClose>
                        <Button type="submit" :disabled="processing">
                            <Spinner v-if="processing" />
                            Simpan &amp; Jadwalkan Ulang
                        </Button>
                    </DialogFooter>
                </form>
            </template>
        </DialogContent>
    </Dialog>
</template>
