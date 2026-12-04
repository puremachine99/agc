<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { UserMinus } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import CollectorListController from '@/actions/App/Http/Controllers/Billing/CollectorListController';
import DataTable from '@/components/data-view/DataTable.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { usePermissions } from '@/composables/usePermissions';

type SalesOption = { id: number; name: string };

type ClientRow = {
    id: number;
    name: string;
    sales: { id: number; name: string } | null;
    collector_list_id: number | null;
};

type CollectorListItem = {
    id: number;
    name: string;
};

const open = defineModel<boolean>('open', { required: true });

const props = defineProps<{
    list: CollectorListItem | null;
    clients: ClientRow[];
    salesOptions: SalesOption[];
}>();

const members = computed(() =>
    props.list
        ? props.clients.filter(
              (client) => client.collector_list_id === props.list?.id,
          )
        : [],
);

const availableClients = computed(() =>
    props.list
        ? props.clients.filter((client) => client.collector_list_id === null)
        : [],
);

const availableColumns = [
    { key: 'select', label: '' },
    { key: 'name', label: 'Nama', sortable: true },
    {
        key: 'sales',
        label: 'Sales',
        sortable: true,
        sortValue: (row: ClientRow) => row.sales?.name ?? null,
    },
];

const selectedClientIds = ref<Set<number>>(new Set());
const visibleAvailableRows = ref<ClientRow[]>([]);
const salesIdToAdd = ref('');
const isSubmitting = ref(false);

watch(open, (isOpen) => {
    if (!isOpen) {
        return;
    }

    selectedClientIds.value = new Set();
    salesIdToAdd.value = '';
});

function toggleSelect(id: number, checked: boolean) {
    if (checked) {
        selectedClientIds.value.add(id);
    } else {
        selectedClientIds.value.delete(id);
    }

    selectedClientIds.value = new Set(selectedClientIds.value);
}

const allVisibleSelected = computed(
    () =>
        visibleAvailableRows.value.length > 0 &&
        visibleAvailableRows.value.every((client) =>
            selectedClientIds.value.has(client.id),
        ),
);

function toggleSelectAllVisible(checked: boolean) {
    const visibleIds = visibleAvailableRows.value.map((client) => client.id);

    if (checked) {
        selectedClientIds.value = new Set([
            ...selectedClientIds.value,
            ...visibleIds,
        ]);
    } else {
        const remaining = new Set(selectedClientIds.value);
        visibleIds.forEach((id) => remaining.delete(id));
        selectedClientIds.value = remaining;
    }
}

function addFromSales() {
    if (!props.list || !salesIdToAdd.value) {
        return;
    }

    isSubmitting.value = true;

    router.post(
        CollectorListController.syncClients.url(props.list.id),
        { sales_id: Number(salesIdToAdd.value) },
        {
            preserveScroll: true,
            onSuccess: () => {
                salesIdToAdd.value = '';
            },
            onFinish: () => {
                isSubmitting.value = false;
            },
        },
    );
}

function addSelectedClients() {
    if (!props.list || selectedClientIds.value.size === 0) {
        return;
    }

    isSubmitting.value = true;

    router.post(
        CollectorListController.syncClients.url(props.list.id),
        { client_ids: [...selectedClientIds.value] },
        {
            preserveScroll: true,
            onSuccess: () => {
                selectedClientIds.value = new Set();
            },
            onFinish: () => {
                isSubmitting.value = false;
            },
        },
    );
}

function removeMember(client: ClientRow) {
    if (!props.list) {
        return;
    }

    router.delete(
        CollectorListController.removeClient.url({
            collectorList: props.list.id,
            client: client.id,
        }),
        { preserveScroll: true },
    );
}
const { can } = usePermissions();
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="flex max-h-[85vh] flex-col sm:max-w-4xl">
            <DialogHeader>
                <DialogTitle>
                    Kelola Client
                    <span class="font-normal text-muted-foreground">
                        — {{ list?.name }}
                    </span>
                </DialogTitle>
            </DialogHeader>

            <div
                class="grid min-h-0 flex-1 gap-6 overflow-y-auto md:grid-cols-2 md:overflow-hidden"
            >
                <div
                    class="flex min-h-0 flex-col gap-2 md:overflow-y-auto md:pr-2"
                >
                    <p class="text-sm font-medium">
                        Anggota rute ({{ members.length }})
                    </p>
                    <div
                        v-if="members.length === 0"
                        class="rounded-lg border border-dashed border-sidebar-border/70 p-4 text-center text-sm text-muted-foreground dark:border-sidebar-border"
                    >
                        Belum ada client di rute ini.
                    </div>
                    <ul
                        v-else
                        class="flex flex-col divide-y divide-sidebar-border/70"
                    >
                        <li
                            v-for="client in members"
                            :key="client.id"
                            class="flex items-center justify-between gap-2 py-2 text-sm"
                        >
                            <span>
                                {{ client.name }}
                                <span class="text-xs text-muted-foreground">
                                    ({{ client.sales?.name ?? '-' }})
                                </span>
                            </span>
                            <Button
                                v-if="can('collector_lists.assign_clients')"
                                variant="ghost"
                                size="icon-sm"
                                @click="removeMember(client)"
                            >
                                <UserMinus class="size-4" />
                            </Button>
                        </li>
                    </ul>
                </div>

                <div
                    class="flex min-h-0 flex-col gap-6 border-t border-sidebar-border/70 pt-4 md:overflow-y-auto md:border-t-0 md:border-l md:pt-0 md:pl-6 dark:border-sidebar-border"
                >
                    <div class="flex flex-col gap-2">
                        <p class="text-sm font-medium">
                            Tambah semua client dari sales
                        </p>
                        <div class="flex gap-2">
                            <Select v-model="salesIdToAdd">
                                <SelectTrigger class="flex-1">
                                    <SelectValue placeholder="Pilih sales..." />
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
                            <Button
                                v-if="can('collector_lists.assign_clients')"
                                :disabled="!salesIdToAdd || isSubmitting"
                                @click="addFromSales"
                            >
                                Tambah
                            </Button>
                        </div>
                    </div>

                    <div
                        class="flex flex-col gap-2 border-t border-sidebar-border/70 pt-4 dark:border-sidebar-border"
                    >
                        <div class="flex items-center justify-between">
                            <p class="text-sm font-medium">
                                Tambah client manual
                            </p>
                            <Button
                                v-if="can('collector_lists.assign_clients')"
                                size="sm"
                                :disabled="
                                    selectedClientIds.size === 0 || isSubmitting
                                "
                                @click="addSelectedClients"
                            >
                                Tambah yang dipilih ({{
                                    selectedClientIds.size
                                }})
                            </Button>
                        </div>

                        <DataTable
                            :columns="availableColumns"
                            :rows="availableClients"
                            :row-key="(row) => row.id"
                            search-placeholder="Cari client..."
                            @visible-rows="
                                (rows) => (visibleAvailableRows = rows)
                            "
                        >
                            <template #header-select>
                                <Checkbox
                                    :model-value="allVisibleSelected"
                                    @update:model-value="
                                        (v) =>
                                            toggleSelectAllVisible(v === true)
                                    "
                                />
                            </template>
                            <template #cell-select="{ row }">
                                <Checkbox
                                    :model-value="selectedClientIds.has(row.id)"
                                    @update:model-value="
                                        (v) => toggleSelect(row.id, v === true)
                                    "
                                />
                            </template>
                            <template #cell-sales="{ row }">
                                {{ row.sales?.name ?? '-' }}
                            </template>
                            <template #empty>
                                Tidak ada client lain yang bisa ditambahkan.
                            </template>
                        </DataTable>
                    </div>
                </div>
            </div>
        </DialogContent>
    </Dialog>
</template>
