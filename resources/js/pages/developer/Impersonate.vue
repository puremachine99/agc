<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { LogIn } from '@lucide/vue';
import ImpersonationController from '@/actions/App/Http/Controllers/Developer/ImpersonationController';
import ConfirmPasswordDialog from '@/components/ConfirmPasswordDialog.vue';
import DataTable from '@/components/data-view/DataTable.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { confirmAction } from '@/composables/useConfirm';
import { usePasswordConfirmation } from '@/composables/usePasswordConfirmation';
import { index } from '@/routes/developer/impersonate';

type ImpersonatableUser = {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    roles: string[];
    can_impersonate: boolean;
};

defineProps<{
    users: ImpersonatableUser[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Developer', href: index() },
            { title: 'User Impersonation', href: index() },
        ],
    },
});

const columns = [
    { key: 'name', label: 'Nama', sortable: true },
    { key: 'email', label: 'Email', sortable: true },
    {
        key: 'roles',
        label: 'Role',
        sortable: true,
        sortValue: (row: ImpersonatableUser) => row.roles.join(','),
    },
];

const {
    isDialogOpen: isConfirmOpen,
    withConfirmedPassword,
    handleConfirmed,
} = usePasswordConfirmation();

async function impersonate(user: ImpersonatableUser) {
    if (
        !(await confirmAction({
            title: `Login sebagai "${user.name}"?`,
            confirmLabel: 'Login',
        }))
    ) {
        return;
    }

    withConfirmedPassword(() => {
        router.post(ImpersonationController.store.url(user.id));
    });
}
</script>

<template>
    <Head title="User Impersonation" />

    <div class="flex flex-col gap-6 p-4">
        <div>
            <h1 class="text-lg font-semibold">User Impersonation</h1>
            <p class="text-sm text-muted-foreground">
                Login sebagai user lain untuk melihat aplikasi persis seperti
                yang mereka lihat. Sesi impersonate dicatat di log. Gunakan
                tombol "Kembali ke Admin" di bagian atas untuk keluar. Akun
                admin tidak bisa di-impersonate.
            </p>
        </div>

        <DataTable
            :columns="columns"
            :rows="users"
            :row-key="(row) => row.id"
            search-placeholder="Cari user..."
        >
            <template #cell-roles="{ row }">
                <div class="flex flex-wrap gap-1">
                    <Badge
                        v-for="role in row.roles"
                        :key="role"
                        :variant="
                            role === 'admin' ? 'destructive' : 'secondary'
                        "
                    >
                        {{ role }}
                    </Badge>
                </div>
            </template>
            <template #actions="{ row }">
                <div class="flex justify-end">
                    <Button
                        size="sm"
                        variant="outline"
                        :disabled="!row.can_impersonate"
                        @click="impersonate(row)"
                    >
                        <LogIn class="size-4" />
                        Login sebagai
                    </Button>
                </div>
            </template>
        </DataTable>

        <ConfirmPasswordDialog
            v-model:open="isConfirmOpen"
            @confirmed="handleConfirmed"
        />
    </div>
</template>
