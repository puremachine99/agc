<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { Pencil } from '@lucide/vue';
import { computed, ref } from 'vue';
import TeknisiController from '@/actions/App/Http/Controllers/Teknisi/TeknisiController';
import DataGrid from '@/components/data-view/DataGrid.vue';
import DataTable from '@/components/data-view/DataTable.vue';
import StatTile from '@/components/data-view/StatTile.vue';
import ViewModeToggle from '@/components/data-view/ViewModeToggle.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { useViewMode } from '@/composables/useViewMode';
import { index } from '@/routes/teknisi';
import { index as usersIndex } from '@/routes/users';

type TeknisiType = 'maintenance' | 'psb';

type Teknisi = {
    id: number;
    name: string;
    phone: string | null;
    type: TeknisiType;
    employment: 'employee' | 'freelance';
    user: { id: number; email: string } | null;
    pending_count: number;
    in_progress_count: number;
    completed_count: number;
};

const props = defineProps<{
    teknisi: Teknisi[];
    canManage: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Data Teknisi', href: index() }],
    },
});

const viewMode = useViewMode('teknisi');

const typeLabel: Record<TeknisiType, string> = {
    maintenance: 'Maintenance',
    psb: 'PSB',
};

const maintenanceCount = computed(
    () => props.teknisi.filter((t) => t.type === 'maintenance').length,
);
const psbCount = computed(
    () => props.teknisi.filter((t) => t.type === 'psb').length,
);
const activeWorkOrderCount = computed(() =>
    props.teknisi.reduce(
        (sum, t) => sum + t.pending_count + t.in_progress_count,
        0,
    ),
);

const columns = [
    { key: 'name', label: 'Nama', sortable: true },
    { key: 'phone', label: 'No. HP' },
    { key: 'type', label: 'Jenis', sortable: true },
    {
        key: 'pending_count',
        label: 'WO Pending',
        sortable: true,
        sortValue: (row: Teknisi) => row.pending_count,
    },
    {
        key: 'in_progress_count',
        label: 'WO Dikerjakan',
        sortable: true,
        sortValue: (row: Teknisi) => row.in_progress_count,
    },
    {
        key: 'completed_count',
        label: 'WO Selesai',
        sortable: true,
        sortValue: (row: Teknisi) => row.completed_count,
    },
];

const isFormOpen = ref(false);
const editing = ref<Teknisi | null>(null);
const type = ref<TeknisiType>('maintenance');
const employment = ref<'employee' | 'freelance'>('employee');

function openEdit(teknisi: Teknisi) {
    editing.value = teknisi;
    type.value = teknisi.type;
    employment.value = teknisi.employment;
    isFormOpen.value = true;
}
</script>

<template>
    <Head title="Data Teknisi" />

    <div class="flex flex-col gap-6 p-4">
        <div class="flex items-center justify-between gap-4">
            <div>
                <h1 class="text-lg font-semibold">Data Teknisi</h1>
                <p class="text-sm text-muted-foreground">
                    Daftar teknisi beserta beban work order-nya. Teknisi baru
                    ditambahkan lewat
                    <Link
                        v-if="canManage"
                        :href="usersIndex()"
                        class="underline underline-offset-4"
                        >Manajemen User</Link
                    ><span v-else>Manajemen User</span>
                    dengan role teknisi.
                </p>
            </div>
            <ViewModeToggle v-model="viewMode" />
        </div>

        <div class="grid grid-cols-2 gap-4 sm:grid-cols-4">
            <StatTile label="Total Teknisi" :value="teknisi.length" />
            <StatTile label="Maintenance" :value="maintenanceCount" />
            <StatTile label="PSB" :value="psbCount" />
            <StatTile
                label="WO Aktif"
                :value="activeWorkOrderCount"
                hint="Pending + sedang dikerjakan"
            />
        </div>

        <DataTable
            v-if="viewMode === 'table'"
            :columns="columns"
            :rows="teknisi"
            :row-key="(row) => row.id"
        >
            <template #cell-name="{ row }">
                <p>{{ row.name }}</p>
                <p v-if="row.user" class="text-xs text-muted-foreground">
                    {{ row.user.email }}
                </p>
            </template>
            <template #cell-phone="{ row }">
                {{ row.phone ?? '-' }}
            </template>
            <template #cell-type="{ row }">
                <Badge variant="secondary">{{ typeLabel[row.type] }}</Badge>
                <Badge
                    v-if="row.employment === 'freelance'"
                    variant="outline"
                    class="ml-1"
                    >Freelance</Badge
                >
            </template>
            <template v-if="canManage" #actions="{ row }">
                <div class="flex justify-end gap-1">
                    <Button
                        variant="ghost"
                        size="icon-sm"
                        @click="openEdit(row)"
                    >
                        <Pencil class="size-4" />
                    </Button>
                </div>
            </template>
            <template #empty>Belum ada teknisi.</template>
        </DataTable>

        <DataGrid v-else :items="teknisi" :row-key="(item) => item.id">
            <template #default="{ item }">
                <div class="flex flex-col gap-2">
                    <div class="flex items-start justify-between">
                        <div>
                            <p class="font-medium">{{ item.name }}</p>
                            <p class="text-xs text-muted-foreground">
                                {{ item.phone ?? item.user?.email ?? '-' }}
                            </p>
                        </div>
                        <Badge variant="secondary">
                            {{ typeLabel[item.type] }}
                        </Badge>
                    </div>
                    <p class="text-xs text-muted-foreground">
                        WO pending: {{ item.pending_count }} · dikerjakan:
                        {{ item.in_progress_count }} · selesai:
                        {{ item.completed_count }}
                    </p>
                    <div v-if="canManage" class="mt-2 flex justify-end gap-1">
                        <Button
                            variant="ghost"
                            size="icon-sm"
                            @click="openEdit(item)"
                        >
                            <Pencil class="size-4" />
                        </Button>
                    </div>
                </div>
            </template>
            <template #empty>Belum ada teknisi.</template>
        </DataGrid>

        <Dialog v-if="canManage" v-model:open="isFormOpen">
            <DialogContent class="sm:max-w-md">
                <Form
                    v-if="editing"
                    v-bind="TeknisiController.update.form(editing.id)"
                    @success="isFormOpen = false"
                    v-slot="{ errors, processing }"
                    class="space-y-4"
                >
                    <DialogHeader>
                        <DialogTitle
                            >Edit Teknisi — {{ editing.name }}</DialogTitle
                        >
                    </DialogHeader>

                    <div class="grid gap-2">
                        <Label>Jenis</Label>
                        <Select v-model="type">
                            <SelectTrigger>
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="maintenance"
                                    >Maintenance</SelectItem
                                >
                                <SelectItem value="psb">PSB</SelectItem>
                            </SelectContent>
                        </Select>
                        <input type="hidden" name="type" :value="type" />
                        <InputError :message="errors.type" />
                    </div>

                    <div class="grid gap-2">
                        <Label>Status kerja</Label>
                        <Select v-model="employment">
                            <SelectTrigger>
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="employee"
                                    >Karyawan sendiri (bisa dapat
                                    lembur)</SelectItem
                                >
                                <SelectItem value="freelance"
                                    >Freelance (dibayar per
                                    pekerjaan)</SelectItem
                                >
                            </SelectContent>
                        </Select>
                        <input
                            type="hidden"
                            name="employment"
                            :value="employment"
                        />
                        <InputError :message="errors.employment" />
                    </div>

                    <p class="text-xs text-muted-foreground">
                        Nama dan no. HP mengikuti akun user-nya, ubah lewat
                        Manajemen User.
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
    </div>
</template>
