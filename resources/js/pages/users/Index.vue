<script setup lang="ts">
import { Form, Head, Link, router } from '@inertiajs/vue3';
import { Lock, Pencil, Plus, ShieldCheck, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import UserController from '@/actions/App/Http/Controllers/UserController';
import DataGrid from '@/components/data-view/DataGrid.vue';
import DataTable from '@/components/data-view/DataTable.vue';
import StatTile from '@/components/data-view/StatTile.vue';
import ViewModeToggle from '@/components/data-view/ViewModeToggle.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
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
import { confirmAction } from '@/composables/useConfirm';
import { usePermissions } from '@/composables/usePermissions';
import { useViewMode } from '@/composables/useViewMode';
import { index as rolesIndex } from '@/routes/roles';
import { index } from '@/routes/users';

type Role = string;

type RoleOption = {
    slug: string;
    name: string;
    description: string | null;
    is_super_admin: boolean;
    assignable: boolean;
};

type User = {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    roles: Role[];
    created_at: string;
    sales: { id: number; status: string } | null;
    teknisi: { id: number; type: string } | null;
    uses_admin_account: boolean;
    can_manage: boolean;
};

const props = defineProps<{
    users: User[];
    roleOptions: RoleOption[];
}>();

const { can } = usePermissions();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Pengguna', href: index() }],
    },
});

const viewMode = useViewMode('users');

function countByRole(role: Role): number {
    return props.users.filter((user) => user.roles.includes(role)).length;
}

const roleBySlug = computed(
    () => new Map(props.roleOptions.map((role) => [role.slug, role])),
);

function roleLabel(slug: Role): string {
    return roleBySlug.value.get(slug)?.name ?? slug;
}

function roleVariant(
    slug: Role,
): 'default' | 'secondary' | 'outline' | 'destructive' {
    const role = roleBySlug.value.get(slug);

    if (!role) {
        return 'outline';
    }

    return role.is_super_admin ? 'destructive' : 'secondary';
}

const defaultRoles = computed<Role[]>(() =>
    props.roleOptions.some(
        (role) => role.slug === 'collector' && role.assignable,
    )
        ? ['collector']
        : [],
);

const columns = [
    { key: 'id', label: 'ID', sortable: true },
    { key: 'name', label: 'Nama', sortable: true },
    { key: 'email', label: 'Email', sortable: true },
    { key: 'phone', label: 'No. HP' },
    {
        key: 'roles',
        label: 'Role',
        sortable: true,
        sortValue: (row: User) => row.roles.join(','),
    },
];

const isDialogOpen = ref(false);
const editing = ref<User | null>(null);
const selectedRoles = ref<Role[]>([]);
const teknisiType = ref<'maintenance' | 'psb'>('maintenance');
const usesAdminAccount = ref(false);

const formAction = computed(() =>
    editing.value
        ? UserController.update.form(editing.value.id)
        : UserController.store.form(),
);

function toggleRole(role: Role, checked: boolean) {
    if (checked) {
        if (!selectedRoles.value.includes(role)) {
            selectedRoles.value = [...selectedRoles.value, role];
        }
    } else {
        selectedRoles.value = selectedRoles.value.filter((r) => r !== role);
    }
}

function openCreate() {
    editing.value = null;
    selectedRoles.value = [...defaultRoles.value];
    teknisiType.value = 'maintenance';
    usesAdminAccount.value = false;
    isDialogOpen.value = true;
}

function openEdit(user: User) {
    editing.value = user;
    selectedRoles.value = [...user.roles];
    teknisiType.value =
        (user.teknisi?.type as 'maintenance' | 'psb') ?? 'maintenance';
    usesAdminAccount.value = user.uses_admin_account;
    isDialogOpen.value = true;
}

async function destroyUser(user: User) {
    if (
        !(await confirmAction({
            title: `Hapus user "${user.name}"?`,
            confirmLabel: 'Hapus',
            destructive: true,
        }))
    ) {
        return;
    }

    router.delete(UserController.destroy.url(user.id), {
        preserveScroll: true,
    });
}
</script>

<template>
    <Head title="Pengguna" />

    <div class="flex flex-col gap-6 p-4">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-lg font-semibold">Pengguna</h1>
                <p class="text-sm text-muted-foreground">
                    Tim internal. Satu user bisa punya lebih dari satu role; hak
                    aksesnya digabung, dan data sales / teknisi terkait otomatis
                    menyesuaikan.
                </p>
            </div>
            <div class="flex items-center gap-2">
                <ViewModeToggle v-model="viewMode" />
                <Button v-if="can('roles.view')" as-child variant="outline">
                    <Link :href="rolesIndex()">
                        <ShieldCheck class="size-4" />
                        Atur Role
                    </Link>
                </Button>
                <Button v-if="can('users.create')" @click="openCreate">
                    <Plus class="size-4" />
                    Tambah User
                </Button>
            </div>
        </div>

        <div class="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-5">
            <StatTile label="Total User" :value="users.length" />
            <StatTile
                v-for="role in roleOptions"
                :key="role.slug"
                :label="role.name"
                :value="countByRole(role.slug)"
            />
        </div>

        <DataTable
            v-if="viewMode === 'table'"
            :columns="columns"
            :rows="users"
            :row-key="(row) => row.id"
        >
            <template #cell-phone="{ row }">
                {{ row.phone ?? '-' }}
            </template>
            <template #cell-roles="{ row }">
                <div class="flex flex-wrap gap-1">
                    <Badge
                        v-for="r in row.roles"
                        :key="r"
                        :variant="roleVariant(r)"
                    >
                        {{ roleLabel(r) }}
                    </Badge>
                </div>
            </template>
            <template #actions="{ row }">
                <div class="flex justify-end gap-1">
                    <Button
                        v-if="can('users.update') && row.can_manage"
                        variant="ghost"
                        size="icon-sm"
                        @click="openEdit(row)"
                    >
                        <Pencil class="size-4" />
                    </Button>
                    <Button
                        v-if="can('users.delete') && row.can_manage"
                        variant="ghost"
                        size="icon-sm"
                        @click="destroyUser(row)"
                    >
                        <Trash2 class="size-4" />
                    </Button>
                </div>
            </template>
        </DataTable>

        <DataGrid v-else :items="users" :row-key="(item) => item.id">
            <template #default="{ item }">
                <div class="flex flex-col gap-2">
                    <div class="flex items-start justify-between">
                        <div>
                            <p class="font-medium">{{ item.name }}</p>
                            <p class="text-xs text-muted-foreground">
                                {{ item.email }}
                            </p>
                        </div>
                        <div class="flex flex-wrap justify-end gap-1">
                            <Badge
                                v-for="r in item.roles"
                                :key="r"
                                :variant="roleVariant(r)"
                            >
                                {{ roleLabel(r) }}
                            </Badge>
                        </div>
                    </div>
                    <p class="text-xs text-muted-foreground">
                        HP: {{ item.phone ?? '-' }}
                    </p>
                    <div class="mt-2 flex justify-end gap-1">
                        <Button
                            v-if="can('users.update') && item.can_manage"
                            variant="ghost"
                            size="icon-sm"
                            @click="openEdit(item)"
                        >
                            <Pencil class="size-4" />
                        </Button>
                        <Button
                            v-if="can('users.delete') && item.can_manage"
                            variant="ghost"
                            size="icon-sm"
                            @click="destroyUser(item)"
                        >
                            <Trash2 class="size-4" />
                        </Button>
                    </div>
                </div>
            </template>
        </DataGrid>

        <Dialog v-model:open="isDialogOpen">
            <DialogContent class="sm:max-w-xl">
                <Form
                    v-bind="formAction"
                    @success="isDialogOpen = false"
                    v-slot="{ errors, processing }"
                    class="space-y-4"
                >
                    <DialogHeader>
                        <DialogTitle>
                            {{ editing ? 'Edit User' : 'Tambah User' }}
                        </DialogTitle>
                    </DialogHeader>

                    <div class="grid grid-cols-2 gap-4">
                        <div class="grid gap-2">
                            <Label for="name">Nama</Label>
                            <Input
                                id="name"
                                name="name"
                                :default-value="editing?.name"
                                required
                            />
                            <InputError :message="errors.name" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="email">Email</Label>
                            <Input
                                id="email"
                                name="email"
                                type="email"
                                :default-value="editing?.email"
                                required
                            />
                            <InputError :message="errors.email" />
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div class="grid gap-2">
                            <Label for="phone">No. HP</Label>
                            <Input
                                id="phone"
                                name="phone"
                                :default-value="editing?.phone ?? ''"
                            />
                            <InputError :message="errors.phone" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="password">
                                Password
                                <span
                                    v-if="editing"
                                    class="text-xs text-muted-foreground"
                                >
                                    (kosongkan jika tidak diubah)
                                </span>
                            </Label>
                            <Input
                                id="password"
                                name="password"
                                type="password"
                                :required="!editing"
                            />
                            <InputError :message="errors.password" />
                        </div>
                    </div>

                    <div class="grid gap-2">
                        <Label>Role</Label>
                        <div class="grid gap-2 sm:grid-cols-2">
                            <label
                                v-for="option in roleOptions"
                                :key="option.slug"
                                class="flex items-start gap-2 rounded-md border p-2 text-sm"
                                :class="
                                    option.assignable
                                        ? 'cursor-pointer'
                                        : 'opacity-60'
                                "
                                :title="
                                    option.assignable
                                        ? undefined
                                        : 'Hak akses role ini melebihi milik Anda'
                                "
                            >
                                <Checkbox
                                    class="mt-0.5"
                                    :model-value="
                                        selectedRoles.includes(option.slug)
                                    "
                                    :disabled="!option.assignable"
                                    @update:model-value="
                                        (checked) =>
                                            toggleRole(option.slug, !!checked)
                                    "
                                />
                                <span>
                                    <span
                                        class="flex items-center gap-1 font-medium"
                                    >
                                        {{ option.name }}
                                        <Lock
                                            v-if="!option.assignable"
                                            class="size-3 text-muted-foreground"
                                        />
                                    </span>
                                    <span
                                        v-if="option.description"
                                        class="block text-xs text-muted-foreground"
                                    >
                                        {{ option.description }}
                                    </span>
                                </span>
                            </label>
                        </div>
                        <input
                            v-for="r in selectedRoles"
                            :key="r"
                            type="hidden"
                            name="roles[]"
                            :value="r"
                        />
                        <InputError :message="errors.roles" />
                    </div>

                    <div
                        v-if="selectedRoles.includes('teknisi')"
                        class="grid gap-2"
                    >
                        <Label>Tipe Teknisi</Label>
                        <Select v-model="teknisiType">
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
                        <input
                            type="hidden"
                            name="teknisi_type"
                            :value="teknisiType"
                        />
                        <InputError :message="errors.teknisi_type" />
                    </div>

                    <div
                        v-if="selectedRoles.includes('collector')"
                        class="grid gap-2"
                    >
                        <label
                            class="flex items-start gap-2 rounded-md border border-sidebar-border/70 p-2 text-sm dark:border-sidebar-border"
                        >
                            <Checkbox
                                class="mt-0.5"
                                :model-value="usesAdminAccount"
                                @update:model-value="
                                    (checked) =>
                                        (usesAdminAccount = checked === true)
                                "
                            />
                            <span>
                                <span class="block font-medium">
                                    Terima transfer ke rekening admin
                                </span>
                                <span
                                    class="block text-xs text-muted-foreground"
                                >
                                    Pelanggan transfer langsung ke rekening
                                    admin, jadi collector tidak perlu setor dan
                                    hanya dapat komisi. Jadi pilihan awal saat
                                    mencatat transfer, bisa diubah per
                                    pembayaran.
                                </span>
                            </span>
                        </label>
                        <input
                            type="hidden"
                            name="uses_admin_account"
                            :value="usesAdminAccount ? 1 : 0"
                        />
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
