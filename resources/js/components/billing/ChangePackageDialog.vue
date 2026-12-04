<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import ClientPackageController from '@/actions/App/Http/Controllers/Billing/ClientPackageController';
import ConfirmPasswordDialog from '@/components/ConfirmPasswordDialog.vue';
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
import { usePasswordConfirmation } from '@/composables/usePasswordConfirmation';
import { formatRupiah } from '@/lib/format';

type PackageOption = {
    id: number;
    name: string;
    price: number;
};

const open = defineModel<boolean>('open', { required: true });

const props = defineProps<{
    client: { id: number; package_id: number } | null;
    packageOptions: PackageOption[];
}>();

const packageId = ref('');
const note = ref('');
const processing = ref(false);
const errorMessage = ref<string | null>(null);

watch(
    () => props.client,
    () => {
        packageId.value = '';
        note.value = '';
        errorMessage.value = null;
    },
);

// Changing a client's package is a sensitive action: it's only sent once
// the user has (recently) confirmed their password.
const {
    isDialogOpen: isConfirmOpen,
    withConfirmedPassword,
    handleConfirmed,
} = usePasswordConfirmation();

function submit() {
    if (!props.client || !packageId.value) {
        return;
    }

    withConfirmedPassword(sendChange);
}

function sendChange() {
    if (!props.client) {
        return;
    }

    processing.value = true;
    errorMessage.value = null;

    router.patch(
        ClientPackageController.update.url(props.client.id),
        { package_id: Number(packageId.value), note: note.value || null },
        {
            preserveScroll: true,
            onError: (errors) => {
                errorMessage.value =
                    (Object.values(errors)[0] as string | undefined) ??
                    'Gagal mengubah paket.';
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
        <DialogContent class="sm:max-w-md">
            <template v-if="client">
                <DialogHeader>
                    <DialogTitle>Ubah Paket</DialogTitle>
                </DialogHeader>

                <div class="space-y-4">
                    <p class="text-sm text-muted-foreground">
                        Tagihan yang sudah dibuat tidak akan berubah. Paket baru
                        berlaku mulai periode berikutnya yang belum ditagih.
                    </p>

                    <div class="grid gap-2">
                        <Label for="package">Paket Baru</Label>
                        <Select v-model="packageId">
                            <SelectTrigger id="package">
                                <SelectValue placeholder="Pilih paket" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="option in packageOptions.filter(
                                        (o) => o.id !== client?.package_id,
                                    )"
                                    :key="option.id"
                                    :value="String(option.id)"
                                >
                                    {{ option.name }} ({{
                                        formatRupiah(option.price)
                                    }}/bln)
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>

                    <div class="grid gap-2">
                        <Label for="note">Catatan</Label>
                        <Input
                            id="note"
                            v-model="note"
                            placeholder="Opsional"
                        />
                    </div>

                    <p v-if="errorMessage" class="text-sm text-destructive">
                        {{ errorMessage }}
                    </p>
                </div>

                <DialogFooter>
                    <DialogClose as-child>
                        <Button variant="secondary" type="button">Batal</Button>
                    </DialogClose>
                    <Button
                        type="button"
                        :disabled="processing || !packageId"
                        @click="submit"
                    >
                        <Spinner v-if="processing" />
                        Simpan
                    </Button>
                </DialogFooter>
            </template>

            <ConfirmPasswordDialog
                v-model:open="isConfirmOpen"
                @confirmed="handleConfirmed"
            />
        </DialogContent>
    </Dialog>
</template>
