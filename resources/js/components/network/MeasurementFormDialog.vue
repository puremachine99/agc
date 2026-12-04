<script setup lang="ts">
import { useHttp } from '@inertiajs/vue3';
import { watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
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

const props = defineProps<{
    /** Endpoint that stores the reading (ODC, ODP or port). */
    url: string | null;
    title: string;
    simulatedDb: number | null;
}>();

const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ saved: [] }>();

const NO_WAVELENGTH = 'none';
const WAVELENGTHS = ['1310', '1490', '1550', '1625'];

const http = useHttp({
    power_dbm: '',
    wavelength_nm: '1490',
    measured_at: '',
    notes: '',
});

/** Current local time in the format a datetime-local input expects. */
function localNow(): string {
    const now = new Date();
    now.setMinutes(now.getMinutes() - now.getTimezoneOffset());

    return now.toISOString().slice(0, 16);
}

watch(open, (isOpen) => {
    if (isOpen) {
        http.reset();
        http.clearErrors();
        http.measured_at = localNow();
    }
});

function submit() {
    if (!props.url) {
        return;
    }

    http.transform((data) => ({
        power_dbm: data.power_dbm === '' ? null : Number(data.power_dbm),
        wavelength_nm:
            data.wavelength_nm === NO_WAVELENGTH
                ? null
                : Number(data.wavelength_nm),
        measured_at: data.measured_at === '' ? null : data.measured_at,
        notes: data.notes === '' ? null : data.notes,
    }));

    http.post(props.url, {
        onSuccess: () => {
            open.value = false;
            emit('saved');
        },
    }).catch(() => {
        // Validation errors are shown inline from http.errors.
    });
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Catat Hasil Ukur — {{ title }}</DialogTitle>
            </DialogHeader>

            <form class="space-y-4" @submit.prevent="submit">
                <p class="text-xs text-muted-foreground">
                    Simulasi saat ini:
                    <span class="font-medium"
                        >{{ simulatedDb ?? '-' }} dBm</span
                    >
                </p>

                <div class="grid grid-cols-2 gap-4">
                    <div class="grid gap-2">
                        <Label for="m-power">Hasil ukur OPM (dBm)</Label>
                        <Input
                            id="m-power"
                            v-model="http.power_dbm"
                            type="number"
                            step="0.01"
                            min="-60"
                            max="15"
                            required
                            placeholder="mis. -21.5"
                        />
                        <p
                            v-if="http.errors.power_dbm"
                            class="text-xs text-destructive"
                        >
                            {{ http.errors.power_dbm }}
                        </p>
                    </div>
                    <div class="grid gap-2">
                        <Label for="m-wavelength">Panjang gelombang</Label>
                        <Select v-model="http.wavelength_nm">
                            <SelectTrigger id="m-wavelength" class="w-full">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="wavelength in WAVELENGTHS"
                                    :key="wavelength"
                                    :value="wavelength"
                                >
                                    {{ wavelength }} nm
                                </SelectItem>
                                <SelectItem :value="NO_WAVELENGTH">
                                    Tidak dicatat
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <p
                            v-if="http.errors.wavelength_nm"
                            class="text-xs text-destructive"
                        >
                            {{ http.errors.wavelength_nm }}
                        </p>
                    </div>
                </div>

                <div class="grid gap-2">
                    <Label for="m-measured-at">Waktu ukur</Label>
                    <Input
                        id="m-measured-at"
                        v-model="http.measured_at"
                        type="datetime-local"
                    />
                    <p
                        v-if="http.errors.measured_at"
                        class="text-xs text-destructive"
                    >
                        {{ http.errors.measured_at }}
                    </p>
                </div>

                <div class="grid gap-2">
                    <Label for="m-notes">Catatan</Label>
                    <textarea
                        id="m-notes"
                        v-model="http.notes"
                        rows="2"
                        placeholder="mis. diukur di adapter port 3"
                        class="flex w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm"
                    ></textarea>
                </div>

                <p class="text-xs text-muted-foreground">
                    Teknisi dicatat otomatis sesuai akun yang sedang login.
                </p>

                <DialogFooter>
                    <DialogClose as-child>
                        <Button variant="secondary" type="button">Batal</Button>
                    </DialogClose>
                    <Button type="submit" :disabled="http.processing || !url">
                        <Spinner v-if="http.processing" />
                        Simpan
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
