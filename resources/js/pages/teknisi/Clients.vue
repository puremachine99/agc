<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { Pencil } from '@lucide/vue';
import { computed, ref } from 'vue';
import ClientTechnicalController from '@/actions/App/Http/Controllers/Teknisi/ClientTechnicalController';
import DataGrid from '@/components/data-view/DataGrid.vue';
import DataTable from '@/components/data-view/DataTable.vue';
import ViewModeToggle from '@/components/data-view/ViewModeToggle.vue';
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
import { usePermissions } from '@/composables/usePermissions';
import { useViewMode } from '@/composables/useViewMode';
import { index } from '@/routes/teknisi/clients';

type OdpRef = {
    id: number;
    code: string;
    name: string;
    odc: {
        id: number;
        code: string;
        name: string;
        olt: { id: number; code: string; name: string };
    };
};

type Client = {
    id: number;
    name: string;
    phone: string | null;
    address: string | null;
    odp_id: number | null;
    router_ip: string | null;
    package: { id: number; name: string } | null;
    odp: OdpRef | null;
};

type OdpOption = {
    id: number;
    code: string;
    name: string;
    capacity_ports: number;
    clients_count: number;
    odc: {
        id: number;
        code: string;
        name: string;
        olt: { id: number; code: string; name: string };
    };
};

const props = defineProps<{
    clients: Client[];
    odpOptions: OdpOption[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Lengkapi Data Jaringan', href: index() }],
    },
});

const viewMode = useViewMode('teknisi-clients');

function odpPath(odp: OdpRef | OdpOption | null): string {
    if (!odp) {
        return 'Belum terhubung ke ODP';
    }

    return `${odp.odc.olt.name} → ${odp.odc.name} → ${odp.name}`;
}

const columns = [
    { key: 'name', label: 'Nama', sortable: true },
    {
        key: 'package',
        label: 'Paket',
        sortable: true,
        sortValue: (row: Client) => row.package?.name ?? null,
    },
    {
        key: 'odp',
        label: 'Jalur ODP',
        sortable: true,
        sortValue: (row: Client) => row.odp?.name ?? null,
    },
    { key: 'router_ip', label: 'IP Router', sortable: true },
];

const isFormOpen = ref(false);
const editing = ref<Client | null>(null);
const odpId = ref<string>('none');
const routerIp = ref('');

const availableOdpOptions = computed(() =>
    props.odpOptions.filter(
        (odp) =>
            odp.clients_count < odp.capacity_ports ||
            String(odp.id) === odpId.value,
    ),
);

const formAction = computed(() =>
    editing.value
        ? ClientTechnicalController.update.form(editing.value.id)
        : null,
);

function openEdit(client: Client) {
    editing.value = client;
    odpId.value = client.odp_id ? String(client.odp_id) : 'none';
    routerIp.value = client.router_ip ?? '';
    isFormOpen.value = true;
}
const { can } = usePermissions();
</script>

<template>
    <Head title="Lengkapi Data Jaringan" />

    <div class="flex flex-col gap-6 p-4">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-lg font-semibold">Lengkapi Data Jaringan</h1>
                <p class="text-sm text-muted-foreground">
                    Isi ODP dan IP router client yang belum lengkap, tanpa perlu
                    membuat Work Order. Untuk pekerjaan di lapangan, pakai menu
                    <strong>Work Order</strong>.
                </p>
            </div>
            <ViewModeToggle v-model="viewMode" />
        </div>

        <DataTable
            v-if="viewMode === 'table'"
            :columns="columns"
            :rows="clients"
            :row-key="(row) => row.id"
        >
            <template #cell-name="{ row }">
                {{ row.name }}
                <span class="text-xs text-muted-foreground">
                    ({{ row.id }})
                </span>
            </template>
            <template #cell-package="{ row }">
                {{ row.package?.name ?? '-' }}
            </template>
            <template #cell-odp="{ row }">
                {{ odpPath(row.odp) }}
            </template>
            <template #cell-router_ip="{ row }">
                {{ row.router_ip ?? '-' }}
            </template>
            <template #actions="{ row }">
                <div class="flex justify-end">
                    <Button
                        v-if="can('network_clients.update')"
                        variant="ghost"
                        size="icon-sm"
                        @click="openEdit(row)"
                    >
                        <Pencil class="size-4" />
                    </Button>
                </div>
            </template>
        </DataTable>

        <DataGrid v-else :items="clients" :row-key="(item) => item.id">
            <template #default="{ item }">
                <div class="flex flex-col gap-2">
                    <div class="flex items-start justify-between">
                        <div>
                            <p class="font-medium">{{ item.name }}</p>
                            <p class="text-xs text-muted-foreground">
                                {{ item.id }} · {{ item.package?.name ?? '-' }}
                            </p>
                        </div>
                        <Button
                            v-if="can('network_clients.update')"
                            variant="ghost"
                            size="icon-sm"
                            @click="openEdit(item)"
                        >
                            <Pencil class="size-4" />
                        </Button>
                    </div>
                    <p class="text-xs text-muted-foreground">
                        {{ odpPath(item.odp) }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        IP: {{ item.router_ip ?? '-' }} · HP:
                        {{ item.phone ?? '-' }}
                    </p>
                </div>
            </template>
        </DataGrid>

        <Dialog v-model:open="isFormOpen">
            <DialogContent class="sm:max-w-md">
                <Form
                    v-if="formAction"
                    v-bind="formAction"
                    @success="isFormOpen = false"
                    v-slot="{ errors, processing }"
                    class="space-y-4"
                >
                    <DialogHeader>
                        <DialogTitle
                            >Info Teknis — {{ editing?.name }}</DialogTitle
                        >
                    </DialogHeader>

                    <div class="grid gap-2">
                        <Label>Jalur ODP</Label>
                        <Select v-model="odpId">
                            <SelectTrigger>
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="none">
                                    Belum terhubung ke ODP
                                </SelectItem>
                                <SelectItem
                                    v-for="option in availableOdpOptions"
                                    :key="option.id"
                                    :value="String(option.id)"
                                >
                                    {{ odpPath(option) }} ({{
                                        option.clients_count
                                    }}/{{ option.capacity_ports }}
                                    port)
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <input
                            type="hidden"
                            name="odp_id"
                            :value="odpId === 'none' ? '' : odpId"
                        />
                        <InputError :message="errors.odp_id" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="router_ip">IP Router</Label>
                        <Input
                            id="router_ip"
                            name="router_ip"
                            v-model="routerIp"
                            placeholder="mis. 172.20.33.99"
                        />
                        <InputError :message="errors.router_ip" />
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
