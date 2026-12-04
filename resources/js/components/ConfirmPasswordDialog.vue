<script setup lang="ts">
import { useHttp } from '@inertiajs/vue3';
import { watch } from 'vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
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
import { store } from '@/routes/password/confirm';

const open = defineModel<boolean>('open', { required: true });

const emit = defineEmits<{
    confirmed: [];
}>();

const http = useHttp({
    password: '',
});

watch(open, (isOpen) => {
    if (!isOpen) {
        http.reset();
        http.clearErrors();
    }
});

async function submit() {
    try {
        await http.post(store.url(), {
            onSuccess: () => {
                http.reset();
                emit('confirmed');
            },
        });
    } catch {
        // Validation errors are already exposed through http.errors.
    }
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-md">
            <form class="space-y-4" @submit.prevent="submit">
                <DialogHeader>
                    <DialogTitle>Konfirmasi Password</DialogTitle>
                    <DialogDescription>
                        Ini aksi sensitif. Masukkan password Anda untuk
                        melanjutkan.
                    </DialogDescription>
                </DialogHeader>

                <div class="grid gap-2">
                    <Label for="confirm-password">Password</Label>
                    <PasswordInput
                        id="confirm-password"
                        v-model="http.password"
                        autocomplete="current-password"
                        required
                        autofocus
                    />
                    <InputError :message="http.errors.password" />
                </div>

                <DialogFooter>
                    <DialogClose as-child>
                        <Button variant="secondary" type="button">Batal</Button>
                    </DialogClose>
                    <Button type="submit" :disabled="http.processing">
                        <Spinner v-if="http.processing" />
                        Konfirmasi
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
