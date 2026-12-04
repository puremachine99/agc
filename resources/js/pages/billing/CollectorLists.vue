<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Plus, Settings, Trash2, UserCog } from '@lucide/vue';
import { ref } from 'vue';
import CollectorListController from '@/actions/App/Http/Controllers/Billing/CollectorListController';
import CollectorListFormDialog from '@/components/billing/CollectorListFormDialog.vue';
import CollectorListMembersDialog from '@/components/billing/CollectorListMembersDialog.vue';
import DataGrid from '@/components/data-view/DataGrid.vue';
import DataTable from '@/components/data-view/DataTable.vue';
import StatTile from '@/components/data-view/StatTile.vue';
import ViewModeToggle from '@/components/data-view/ViewModeToggle.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { confirmAction } from '@/composables/useConfirm';
import { usePermissions } from '@/composables/usePermissions';
import { useViewMode } from '@/composables/useViewMode';
import { index } from '@/routes/billing/collector-lists';

type Role = 'admin' | 'sales' | 'sales_referral' | 'teknisi' | 'collector';

type CollectorOption = {
    id: number;
    name: string;
    roles: Role[];
};

type SalesOption = { id: number; name: string };

type CollectorListItem = {
    id: number;
    name: string;
    collector: { id: number; name: string } | null;
    clients_count: number;
};

type ClientRow = {
    id: number;
    name: string;
    sales: { id: number; name: string } | null;
    collector_list_id: number | null;
};

defineProps<{
    lists: CollectorListItem[];
    clients: ClientRow[];
    collectorOptions: CollectorOption[];
    salesOptions: SalesOption[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Pembagian Rute', href: index() }],
    },
});

const viewMode = useViewMode('collector-lists');

const columns = [
    { key: 'name', label: 'Nama Rute', sortable: true },
    {
        key: 'collector',
        label: 'Collector',
        sortable: true,
        sortValue: (row: CollectorListItem) => row.collector?.name ?? null,
    },
    {
        key: 'clients_count',
        label: 'Jumlah Client',
        sortable: true,
        sortValue: (row: CollectorListItem) => row.clients_count,
    },
];

const isFormOpen = ref(false);
const editingList = ref<CollectorListItem | null>(null);

function openCreate() {
    editingList.value = null;
    isFormOpen.value = true;
}

function openEdit(list: CollectorListItem) {
    editingList.value = list;
    isFormOpen.value = true;
}

const isMembersOpen = ref(false);
const managingList = ref<CollectorListItem | null>(null);

function openMembers(list: CollectorListItem) {
    managingList.value = list;
    isMembersOpen.value = true;
}

async function destroyList(list: CollectorListItem) {
    if (
        !(await confirmAction({
            title: `Hapus rute "${list.name}"?`,
            description: 'Client di dalamnya akan menjadi belum ditugaskan.',
            confirmLabel: 'Hapus',
            destructive: true,
        }))
    ) {
        return;
    }

    router.delete(CollectorListController.destroy.url(list.id), {
        preserveScroll: true,
    });
}
const { can } = usePermissions();
</script>

<template>
    <Head title="Pembagian Rute" />

    <div class="flex flex-col gap-6 p-4">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-lg font-semibold">Pembagian Rute</h1>
                <p class="text-sm text-muted-foreground">
                    Kelompokkan client ke dalam rute, lalu tugaskan tiap rute ke
                    seorang collector. Collector hanya melihat tagihan dari
                    rutenya sendiri, jadwalnya ada di Jadwal Penagihan.
                </p>
            </div>
            <div class="flex items-center gap-2">
                <ViewModeToggle v-model="viewMode" />
                <Button
                    v-if="can('collector_lists.create')"
                    @click="openCreate"
                >
                    <Plus class="size-4" />
                    Buat Rute
                </Button>
            </div>
        </div>

        <div class="grid grid-cols-2 gap-4 sm:grid-cols-3">
            <StatTile label="Total List" :value="lists.length" />
            <StatTile
                label="Sudah Ditugaskan"
                :value="lists.filter((list) => list.collector).length"
            />
            <StatTile
                label="Client Belum di Rute"
                :value="
                    clients.filter((client) => !client.collector_list_id).length
                "
            />
        </div>

        <DataTable
            v-if="viewMode === 'table'"
            :columns="columns"
            :rows="lists"
            :row-key="(row) => row.id"
        >
            <template #cell-collector="{ row }">
                <Badge v-if="row.collector" variant="default">
                    {{ row.collector.name }}
                </Badge>
                <span v-else class="text-muted-foreground">-</span>
            </template>
            <template #actions="{ row }">
                <div class="flex justify-end gap-1">
                    <Button
                        variant="ghost"
                        size="icon-sm"
                        @click="openMembers(row)"
                    >
                        <UserCog class="size-4" />
                    </Button>
                    <Button
                        v-if="can('collector_lists.update')"
                        variant="ghost"
                        size="icon-sm"
                        @click="openEdit(row)"
                    >
                        <Settings class="size-4" />
                    </Button>
                    <Button
                        v-if="can('collector_lists.delete')"
                        variant="ghost"
                        size="icon-sm"
                        @click="destroyList(row)"
                    >
                        <Trash2 class="size-4" />
                    </Button>
                </div>
            </template>
        </DataTable>

        <DataGrid v-else :items="lists" :row-key="(item) => item.id">
            <template #default="{ item }">
                <div class="flex flex-col gap-2">
                    <div class="flex items-start justify-between">
                        <p class="font-medium">{{ item.name }}</p>
                        <Badge v-if="item.collector" variant="default">
                            {{ item.collector.name }}
                        </Badge>
                        <span v-else class="text-xs text-muted-foreground">
                            Belum ditugaskan
                        </span>
                    </div>
                    <p class="text-xs text-muted-foreground">
                        {{ item.clients_count }} client
                    </p>
                    <div class="mt-2 flex justify-end gap-1">
                        <Button
                            variant="ghost"
                            size="icon-sm"
                            @click="openMembers(item)"
                        >
                            <UserCog class="size-4" />
                        </Button>
                        <Button
                            v-if="can('collector_lists.update')"
                            variant="ghost"
                            size="icon-sm"
                            @click="openEdit(item)"
                        >
                            <Settings class="size-4" />
                        </Button>
                        <Button
                            v-if="can('collector_lists.delete')"
                            variant="ghost"
                            size="icon-sm"
                            @click="destroyList(item)"
                        >
                            <Trash2 class="size-4" />
                        </Button>
                    </div>
                </div>
            </template>
        </DataGrid>

        <CollectorListFormDialog
            v-model:open="isFormOpen"
            :editing="editingList"
            :collector-options="collectorOptions"
        />

        <CollectorListMembersDialog
            v-model:open="isMembersOpen"
            :list="managingList"
            :clients="clients"
            :sales-options="salesOptions"
        />
    </div>
</template>
