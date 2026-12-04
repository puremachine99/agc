<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import CollectorListController from '@/actions/App/Http/Controllers/Billing/CollectorListController';
import InputError from '@/components/InputError.vue';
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

type Role = 'admin' | 'sales' | 'sales_referral' | 'teknisi' | 'collector';

type CollectorOption = {
    id: number;
    name: string;
    roles: Role[];
};

type CollectorListItem = {
    id: number;
    name: string;
    collector: { id: number; name: string } | null;
};

const open = defineModel<boolean>('open', { required: true });

const props = defineProps<{
    editing: CollectorListItem | null;
    collectorOptions: CollectorOption[];
}>();

const name = ref('');
const collectorId = ref('unassigned');

watch(open, (isOpen) => {
    if (!isOpen) {
        return;
    }

    name.value = props.editing?.name ?? '';
    collectorId.value = props.editing?.collector
        ? String(props.editing.collector.id)
        : 'unassigned';
});

const formAction = computed(() =>
    props.editing
        ? CollectorListController.update.form(props.editing.id)
        : CollectorListController.store.form(),
);
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-md">
            <Form
                v-bind="formAction"
                @success="open = false"
                v-slot="{ errors, processing }"
                class="space-y-4"
            >
                <DialogHeader>
                    <DialogTitle>
                        {{ editing ? 'Edit Rute' : 'Buat Rute' }}
                    </DialogTitle>
                </DialogHeader>

                <div class="grid gap-2">
                    <Label for="name">Nama Rute</Label>
                    <Input id="name" name="name" v-model="name" required />
                    <InputError :message="errors.name" />
                </div>

                <div class="grid gap-2">
                    <Label>Collector</Label>
                    <Select v-model="collectorId">
                        <SelectTrigger>
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="unassigned">
                                Belum ditugaskan
                            </SelectItem>
                            <SelectItem
                                v-for="option in collectorOptions"
                                :key="option.id"
                                :value="String(option.id)"
                            >
                                {{ option.name }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                    <input
                        type="hidden"
                        name="collector_id"
                        :value="collectorId === 'unassigned' ? '' : collectorId"
                    />
                    <InputError :message="errors.collector_id" />
                </div>

                <DialogFooter>
                    <DialogClose as-child>
                        <Button variant="secondary" type="button">Batal</Button>
                    </DialogClose>
                    <Button type="submit" :disabled="processing">
                        <Spinner v-if="processing" />
                        Simpan
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
