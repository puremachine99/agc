<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import ExpenseCategoryController from '@/actions/App/Http/Controllers/Finance/ExpenseCategoryController';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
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

export type ExpenseCategoryGroup = 'fixed' | 'per_client' | 'other';

export type ExpenseCategoryOption = {
    id: number;
    key: string;
    name: string;
    group: ExpenseCategoryGroup;
    is_active: boolean;
};

const open = defineModel<boolean>('open', { required: true });

defineProps<{
    categories: ExpenseCategoryOption[];
}>();

const groupLabel: Record<ExpenseCategoryGroup, string> = {
    fixed: 'Pengeluaran tetap',
    per_client: 'Per client',
    other: 'Lainnya',
};

const name = ref('');
const group = ref<ExpenseCategoryGroup>('fixed');
const errors = ref<Record<string, string>>({});
const processing = ref(false);

function addCategory() {
    processing.value = true;
    errors.value = {};

    router.post(
        ExpenseCategoryController.store.url(),
        { name: name.value, group: group.value },
        {
            preserveScroll: true,
            onError: (e) => (errors.value = e),
            onSuccess: () => {
                name.value = '';
            },
            onFinish: () => {
                processing.value = false;
            },
        },
    );
}

function toggleActive(category: ExpenseCategoryOption) {
    router.put(
        ExpenseCategoryController.update.url(category.id),
        {
            name: category.name,
            group: category.group,
            is_active: !category.is_active,
        },
        { preserveScroll: true },
    );
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="max-h-[90dvh] overflow-y-auto sm:max-w-lg">
            <DialogHeader>
                <DialogTitle>Kategori Pengeluaran</DialogTitle>
                <DialogDescription>
                    Kategori "Per client" wajib memilih client, untuk menghitung
                    modal per pelanggan. Kategori yang dinonaktifkan tetap
                    tampil di pengeluaran lama.
                </DialogDescription>
            </DialogHeader>

            <form class="grid gap-2" @submit.prevent="addCategory">
                <Label for="category-name">Tambah kategori</Label>
                <div class="grid grid-cols-[1fr_9rem_auto] gap-2">
                    <Input
                        id="category-name"
                        v-model="name"
                        placeholder="mis. Perawatan Genset"
                        required
                    />
                    <Select v-model="group">
                        <SelectTrigger>
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="(label, key) in groupLabel"
                                :key="key"
                                :value="key"
                            >
                                {{ label }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                    <Button type="submit" :disabled="processing">
                        <Spinner v-if="processing" />
                        Tambah
                    </Button>
                </div>
                <InputError :message="errors.name ?? errors.group" />
            </form>

            <div
                class="divide-y divide-sidebar-border/70 rounded-md border border-sidebar-border/70 text-sm dark:divide-sidebar-border dark:border-sidebar-border"
            >
                <div
                    v-for="category in categories"
                    :key="category.id"
                    class="flex items-center justify-between gap-2 px-3 py-2"
                >
                    <div>
                        <p
                            :class="
                                category.is_active
                                    ? ''
                                    : 'text-muted-foreground'
                            "
                        >
                            {{ category.name }}
                        </p>
                        <p class="text-xs text-muted-foreground">
                            {{ groupLabel[category.group] }}
                        </p>
                    </div>
                    <div class="flex items-center gap-2">
                        <Badge v-if="!category.is_active" variant="secondary">
                            Nonaktif
                        </Badge>
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            @click="toggleActive(category)"
                        >
                            {{
                                category.is_active ? 'Nonaktifkan' : 'Aktifkan'
                            }}
                        </Button>
                    </div>
                </div>
            </div>
        </DialogContent>
    </Dialog>
</template>
