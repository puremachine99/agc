<script setup lang="ts">
import { Form, Head, router } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { computed, ref } from 'vue';
import ComplaintController from '@/actions/App/Http/Controllers/ComplaintController';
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
import { useViewMode } from '@/composables/useViewMode';
import { index } from '@/routes/complaints';

type ComplaintStatus = 'open' | 'in_progress' | 'closed';

type Complaint = {
    id: number;
    subject: string;
    description: string;
    status: ComplaintStatus;
    created_at: string;
    client: { id: number; name: string };
};

const props = defineProps<{
    complaints: Complaint[];
    canCreate: boolean;
    canUpdateStatus: boolean;
    clientOptions: { id: number; name: string }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Komplain', href: index() }],
    },
});

const viewMode = useViewMode('complaints');

const statusLabel: Record<ComplaintStatus, string> = {
    open: 'Baru',
    in_progress: 'Diproses',
    closed: 'Selesai',
};

const statusVariant: Record<
    ComplaintStatus,
    'default' | 'secondary' | 'destructive'
> = {
    open: 'destructive',
    in_progress: 'secondary',
    closed: 'default',
};

const statusOptions = Object.entries(statusLabel) as [
    ComplaintStatus,
    string,
][];

function updateStatus(complaint: Complaint, status: ComplaintStatus) {
    if (status === complaint.status) {
        return;
    }

    router.patch(
        ComplaintController.updateStatus.url(complaint.id),
        { status },
        { preserveScroll: true },
    );
}

const isFormOpen = ref(false);
const clientId = ref('');

function openCreate() {
    clientId.value = '';
    isFormOpen.value = true;
}

const openCount = computed(
    () => props.complaints.filter((c) => c.status === 'open').length,
);
const inProgressCount = computed(
    () => props.complaints.filter((c) => c.status === 'in_progress').length,
);
const closedCount = computed(
    () => props.complaints.filter((c) => c.status === 'closed').length,
);

function formatDateTime(date: string): string {
    return new Intl.DateTimeFormat('id-ID', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(date));
}

const columns = [
    {
        key: 'client',
        label: 'Client',
        sortable: true,
        sortValue: (row: Complaint) => row.client.name,
    },
    { key: 'subject', label: 'Subjek', sortable: true },
    { key: 'status', label: 'Status', sortable: true },
    {
        key: 'created_at',
        label: 'Tanggal Lapor',
        sortable: true,
        sortValue: (row: Complaint) => new Date(row.created_at).getTime(),
    },
];
</script>

<template>
    <Head title="Komplain" />

    <div class="flex flex-col gap-6 p-4">
        <div class="flex items-center justify-between gap-4">
            <div>
                <h1 class="text-lg font-semibold">Komplain</h1>
                <p class="text-sm text-muted-foreground">
                    Keluhan yang dilaporkan client lewat portal, atau dicatat
                    admin atas nama client (misal laporan via telepon/WA).
                </p>
            </div>
            <Button v-if="canCreate" @click="openCreate">
                <Plus class="size-4" />
                Catat Komplain
            </Button>
        </div>

        <div class="grid grid-cols-2 gap-4 sm:grid-cols-4">
            <StatTile label="Total Komplain" :value="complaints.length" />
            <StatTile label="Baru" :value="openCount" />
            <StatTile label="Diproses" :value="inProgressCount" />
            <StatTile label="Selesai" :value="closedCount" />
        </div>

        <div class="flex justify-end">
            <ViewModeToggle v-model="viewMode" />
        </div>

        <DataTable
            v-if="viewMode === 'table'"
            :columns="columns"
            :rows="props.complaints"
            :row-key="(row) => row.id"
        >
            <template #cell-client="{ row }">
                {{ row.client.name }}
                <span class="text-xs text-muted-foreground">
                    ({{ row.client.id }})
                </span>
            </template>
            <template #cell-status="{ row }">
                <Select
                    v-if="canUpdateStatus"
                    :model-value="row.status"
                    @update:model-value="
                        (v) => updateStatus(row, v as ComplaintStatus)
                    "
                >
                    <SelectTrigger class="h-8 w-32">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem
                            v-for="[value, label] in statusOptions"
                            :key="value"
                            :value="value"
                        >
                            {{ label }}
                        </SelectItem>
                    </SelectContent>
                </Select>
                <Badge v-else :variant="statusVariant[row.status]">
                    {{ statusLabel[row.status] }}
                </Badge>
            </template>
            <template #cell-created_at="{ row }">
                {{ formatDateTime(row.created_at) }}
            </template>
            <template #empty>Belum ada komplain yang tercatat.</template>
        </DataTable>

        <DataGrid v-else :items="props.complaints" :row-key="(item) => item.id">
            <template #default="{ item }">
                <div class="flex flex-col gap-2">
                    <div class="flex items-start justify-between">
                        <div>
                            <p class="font-medium">{{ item.subject }}</p>
                            <p class="text-xs text-muted-foreground">
                                {{ item.client.name }}
                            </p>
                        </div>
                        <Badge :variant="statusVariant[item.status]">
                            {{ statusLabel[item.status] }}
                        </Badge>
                    </div>
                    <p class="text-xs text-muted-foreground">
                        {{ item.description }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        Dilaporkan: {{ formatDateTime(item.created_at) }}
                    </p>
                    <Select
                        v-if="canUpdateStatus"
                        :model-value="item.status"
                        @update:model-value="
                            (v) => updateStatus(item, v as ComplaintStatus)
                        "
                    >
                        <SelectTrigger class="mt-2 h-8 w-full">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="[value, label] in statusOptions"
                                :key="value"
                                :value="value"
                            >
                                {{ label }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </div>
            </template>
            <template #empty>Belum ada komplain yang tercatat.</template>
        </DataGrid>

        <Dialog v-if="canCreate" v-model:open="isFormOpen">
            <DialogContent class="sm:max-w-lg">
                <Form
                    v-bind="ComplaintController.store.form()"
                    @success="isFormOpen = false"
                    v-slot="{ errors, processing }"
                    class="space-y-4"
                >
                    <DialogHeader>
                        <DialogTitle>Catat Komplain</DialogTitle>
                    </DialogHeader>

                    <div class="grid gap-2">
                        <Label>Client</Label>
                        <Select v-model="clientId">
                            <SelectTrigger>
                                <SelectValue placeholder="Pilih client" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="client in clientOptions"
                                    :key="client.id"
                                    :value="String(client.id)"
                                >
                                    {{ client.name }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <input
                            type="hidden"
                            name="client_id"
                            :value="clientId"
                        />
                        <InputError :message="errors.client_id" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="subject">Subjek</Label>
                        <Input id="subject" name="subject" required />
                        <InputError :message="errors.subject" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="description">Deskripsi</Label>
                        <textarea
                            id="description"
                            name="description"
                            rows="4"
                            required
                            class="flex w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm"
                        ></textarea>
                        <InputError :message="errors.description" />
                    </div>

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
