<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { LocateFixed } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import ProspectController from '@/actions/App/Http/Controllers/Teknisi/ProspectController';
import InputError from '@/components/InputError.vue';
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

export type ProspectClient = {
    id: number;
    name: string;
    phone: string | null;
    address: string | null;
    latitude: number | null;
    longitude: number | null;
    package: { id: number } | null;
    has_house_photo?: boolean;
};

const open = defineModel<boolean>('open', { required: true });

const props = defineProps<{
    /** The PSB work order whose prospect is edited; null to add a new prospect. */
    workOrderId: number | null;
    client: ProspectClient | null;
    salesOptions: { id: number; name: string }[];
    packageOptions: { id: number; name: string }[];
}>();

const isEditing = computed(() => props.workOrderId !== null);

const name = ref('');
const salesId = ref('');
const packageId = ref('none');
const phone = ref('');
const address = ref('');
const latitude = ref('');
const longitude = ref('');
const photo = ref<File | null>(null);
const processing = ref(false);
const errors = ref<Record<string, string>>({});
const locating = ref(false);

watch(open, (isOpen) => {
    if (!isOpen) {
        return;
    }

    const client = props.client;

    name.value = client?.name ?? '';
    salesId.value = '';
    packageId.value = client?.package ? String(client.package.id) : 'none';
    phone.value = client?.phone ?? '';
    address.value = client?.address ?? '';
    latitude.value =
        client?.latitude !== null && client ? String(client.latitude) : '';
    longitude.value =
        client?.longitude !== null && client ? String(client.longitude) : '';
    photo.value = null;
    errors.value = {};
});

function useMyLocation() {
    if (!navigator.geolocation) {
        errors.value = { latitude: 'Peramban tidak mendukung lokasi.' };

        return;
    }

    locating.value = true;

    navigator.geolocation.getCurrentPosition(
        (position) => {
            latitude.value = position.coords.latitude.toFixed(7);
            longitude.value = position.coords.longitude.toFixed(7);
            locating.value = false;
        },
        () => {
            errors.value = {
                latitude: 'Lokasi tidak bisa diambil. Izinkan akses lokasi.',
            };
            locating.value = false;
        },
        { enableHighAccuracy: true, timeout: 10000 },
    );
}

function submit() {
    processing.value = true;
    errors.value = {};

    const data = {
        name: name.value,
        package_id: packageId.value === 'none' ? null : packageId.value,
        phone: phone.value || null,
        address: address.value || null,
        latitude: latitude.value || null,
        longitude: longitude.value || null,
        house_photo: photo.value,
    };

    const options = {
        forceFormData: true,
        preserveScroll: true,
        // Keep the work order form open underneath when adding from it.
        preserveState: true,
        onError: (e: Record<string, string>) => (errors.value = e),
        onSuccess: () => {
            open.value = false;
        },
        onFinish: () => {
            processing.value = false;
        },
    };

    if (isEditing.value && props.workOrderId !== null) {
        router.put(
            ProspectController.update.url(props.workOrderId),
            data,
            options,
        );
    } else {
        router.post(
            ProspectController.store.url(),
            { ...data, sales_id: salesId.value },
            options,
        );
    }
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="max-h-[90dvh] overflow-y-auto sm:max-w-lg">
            <form class="space-y-4" @submit.prevent="submit">
                <DialogHeader>
                    <DialogTitle>
                        {{ isEditing ? 'Data Calon PSB' : 'Tambah Calon PSB' }}
                    </DialogTitle>
                    <DialogDescription>
                        Nama, paket, nomor WA, lokasi, dan foto rumah calon
                        pelanggan.
                    </DialogDescription>
                </DialogHeader>

                <div class="grid gap-2">
                    <Label for="prospect-name">Nama</Label>
                    <Input id="prospect-name" v-model="name" required />
                    <InputError :message="errors.name" />
                </div>

                <div v-if="!isEditing" class="grid gap-2">
                    <Label>Sales</Label>
                    <Select v-model="salesId">
                        <SelectTrigger>
                            <SelectValue placeholder="Pilih sales" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="sales in salesOptions"
                                :key="sales.id"
                                :value="String(sales.id)"
                            >
                                {{ sales.name }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                    <InputError :message="errors.sales_id" />
                </div>

                <div class="grid gap-2">
                    <Label>Paket</Label>
                    <Select v-model="packageId">
                        <SelectTrigger>
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="none">Belum dipilih</SelectItem>
                            <SelectItem
                                v-for="option in packageOptions"
                                :key="option.id"
                                :value="String(option.id)"
                            >
                                {{ option.name }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                    <InputError :message="errors.package_id" />
                </div>

                <div class="grid gap-2">
                    <Label for="prospect-phone">No. WhatsApp</Label>
                    <Input
                        id="prospect-phone"
                        v-model="phone"
                        inputmode="tel"
                        placeholder="08xxxxxxxxxx"
                    />
                    <InputError :message="errors.phone" />
                </div>

                <div class="grid gap-2">
                    <Label for="prospect-address">Alamat / patokan</Label>
                    <Input id="prospect-address" v-model="address" />
                    <InputError :message="errors.address" />
                </div>

                <div class="grid gap-2">
                    <div class="flex items-center justify-between">
                        <Label>Lokasi</Label>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            :disabled="locating"
                            @click="useMyLocation"
                        >
                            <Spinner v-if="locating" />
                            <LocateFixed v-else class="size-4" />
                            Pakai lokasi saya
                        </Button>
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <Input
                            v-model="latitude"
                            inputmode="decimal"
                            placeholder="Latitude"
                        />
                        <Input
                            v-model="longitude"
                            inputmode="decimal"
                            placeholder="Longitude"
                        />
                    </div>
                    <InputError :message="errors.latitude" />
                    <InputError :message="errors.longitude" />
                </div>

                <div class="grid gap-2">
                    <Label for="prospect-photo">Foto rumah</Label>
                    <Input
                        id="prospect-photo"
                        type="file"
                        accept="image/*"
                        capture="environment"
                        @change="
                            (event: Event) =>
                                (photo =
                                    (event.target as HTMLInputElement)
                                        .files?.[0] ?? null)
                        "
                    />
                    <p
                        v-if="client?.has_house_photo && !photo"
                        class="text-xs text-muted-foreground"
                    >
                        Sudah ada foto. Pilih file baru untuk menggantinya.
                    </p>
                    <InputError :message="errors.house_photo" />
                </div>

                <DialogFooter
                    class="sticky -bottom-6 -mx-6 -mb-6 border-t bg-background px-6 py-3"
                >
                    <DialogClose as-child>
                        <Button variant="secondary" type="button">Batal</Button>
                    </DialogClose>
                    <Button type="submit" :disabled="processing">
                        <Spinner v-if="processing" />
                        Simpan
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
