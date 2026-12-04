<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { ref } from 'vue';
import SalesTeamController from '@/actions/App/Http/Controllers/SalesTeamController';
import DataTable from '@/components/data-view/DataTable.vue';
import StatTile from '@/components/data-view/StatTile.vue';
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
import { Spinner } from '@/components/ui/spinner';
import { usePermissions } from '@/composables/usePermissions';
import { formatRupiah } from '@/lib/format';
import { commissions } from '@/routes/sales';
import { index } from '@/routes/sales/team';

type TeamMember = {
    id: number;
    user_id: number;
    name: string;
    phone: string | null;
    status: 'active' | 'inactive';
    clients_count: number;
    commission_this_month: number;
    user: { id: number; name: string; email: string };
};

const props = defineProps<{
    isKepala: boolean;
    team: TeamMember[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Tim Saya', href: index() }],
    },
});

const isDialogOpen = ref(false);

const columns = [
    { key: 'name', label: 'Nama', sortable: true },
    { key: 'email', label: 'Email' },
    { key: 'clients', label: 'Client Ditangani' },
    { key: 'commission', label: 'Komisi Bulan Ini' },
    { key: 'status', label: 'Status' },
];

const { can } = usePermissions();
</script>

<template>
    <Head title="Tim Saya" />

    <div class="flex flex-col gap-6 p-4">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-lg font-semibold">Tim Saya</h1>
                <p class="text-sm text-muted-foreground">
                    Anak buah (referral) yang berada di bawahmu, beserta komisi
                    yang sudah mereka hasilkan bulan ini.
                </p>
            </div>
            <Button
                v-if="can('my_team.create') && props.isKepala"
                @click="isDialogOpen = true"
            >
                <Plus class="size-4" />
                Tambah Anak Buah
            </Button>
        </div>

        <p
            v-if="!props.isKepala"
            class="rounded-lg border border-dashed border-sidebar-border/70 p-4 text-sm text-muted-foreground dark:border-sidebar-border"
        >
            Kamu bukan sales kepala, jadi tidak punya anak buah dan tidak bisa
            menambahkannya. Halaman ini hanya untuk sales kepala (sales tanpa
            atasan).
        </p>

        <div v-else class="grid grid-cols-2 gap-4 sm:grid-cols-3">
            <StatTile label="Jumlah Anak Buah" :value="props.team.length" />
            <StatTile
                label="Total Komisi Tim Bulan Ini"
                :value="
                    formatRupiah(
                        props.team.reduce(
                            (sum, m) => sum + m.commission_this_month,
                            0,
                        ),
                    )
                "
            />
        </div>

        <DataTable
            v-if="props.isKepala"
            :columns="columns"
            :rows="props.team"
            :row-key="(row) => row.id"
        >
            <template #cell-email="{ row }">
                {{ row.user.email }}
            </template>
            <template #cell-clients="{ row }">
                {{ row.clients_count }}
            </template>
            <template #cell-commission="{ row }">
                {{ formatRupiah(row.commission_this_month) }}
            </template>
            <template #actions="{ row }">
                <Button
                    v-if="can('commissions.view')"
                    as-child
                    size="sm"
                    variant="outline"
                >
                    <Link :href="commissions({ query: { sales_id: row.id } })">
                        Lihat Komisi
                    </Link>
                </Button>
            </template>
            <template #cell-status="{ row }">
                <Badge
                    :variant="row.status === 'active' ? 'default' : 'secondary'"
                >
                    {{ row.status === 'active' ? 'Aktif' : 'Nonaktif' }}
                </Badge>
            </template>
        </DataTable>

        <p
            v-if="props.isKepala && props.team.length === 0"
            class="rounded-lg border border-dashed border-sidebar-border/70 p-8 text-center text-sm text-muted-foreground dark:border-sidebar-border"
        >
            Belum ada anak buah. Klik "Tambah Anak Buah" untuk mulai membangun
            tim referral-mu.
        </p>

        <Dialog v-model:open="isDialogOpen">
            <DialogContent class="sm:max-w-md">
                <Form
                    v-bind="SalesTeamController.store.form()"
                    @success="isDialogOpen = false"
                    v-slot="{ errors, processing }"
                    class="space-y-4"
                >
                    <DialogHeader>
                        <DialogTitle>Tambah Anak Buah</DialogTitle>
                    </DialogHeader>

                    <div class="grid gap-2">
                        <Label for="name">Nama</Label>
                        <Input id="name" name="name" required />
                        <InputError :message="errors.name" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="email">Email</Label>
                        <Input id="email" name="email" type="email" required />
                        <InputError :message="errors.email" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="phone">No. HP</Label>
                        <Input id="phone" name="phone" />
                        <InputError :message="errors.phone" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="password">Password</Label>
                        <Input
                            id="password"
                            name="password"
                            type="password"
                            required
                        />
                        <InputError :message="errors.password" />
                    </div>

                    <DialogFooter>
                        <DialogClose as-child>
                            <Button variant="secondary" type="button">
                                Batal
                            </Button>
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
