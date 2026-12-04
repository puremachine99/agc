<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    Check,
    Eye,
    Pencil,
    Plus,
    ShieldCheck,
    Trash2,
    Users,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import RoleController from '@/actions/App/Http/Controllers/RoleController';
import StatTile from '@/components/data-view/StatTile.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { confirmAction } from '@/composables/useConfirm';
import { usePermissions } from '@/composables/usePermissions';
import { index } from '@/routes/roles';

type RoleRow = {
    id: number;
    slug: string;
    name: string;
    description: string | null;
    is_system: boolean;
    is_super_admin: boolean;
    permissions: string[];
    users: { id: number; name: string }[];
};

type CatalogModule = {
    key: string;
    label: string;
    description: string;
    permissions: Record<string, { label: string; description?: string }>;
};

type CatalogGroup = {
    key: string;
    label: string;
    modules: CatalogModule[];
};

const props = defineProps<{
    roles: RoleRow[];
    totalPermissions: number;
    catalog: CatalogGroup[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Role & Hak Akses', href: index() }],
    },
});

const { can } = usePermissions();

const tab = ref<'roles' | 'matrix'>('roles');

const customRoleCount = computed(
    () => props.roles.filter((role) => !role.is_system).length,
);

const MAX_USER_CHIPS = 4;

function coverage(role: RoleRow, module: CatalogModule) {
    const keys = Object.keys(module.permissions);
    const granted = keys.filter((key) => role.permissions.includes(key));

    return { granted: granted.length, total: keys.length, labels: granted };
}

function grantedLabels(role: RoleRow, module: CatalogModule): string {
    return coverage(role, module)
        .labels.map((key) => module.permissions[key].label)
        .join(', ');
}

async function destroyRole(role: RoleRow) {
    if (
        !(await confirmAction({
            title: `Hapus role "${role.name}"?`,
            confirmLabel: 'Hapus',
            destructive: true,
        }))
    ) {
        return;
    }

    router.delete(RoleController.destroy.url(role.id), {
        preserveScroll: true,
    });
}
</script>

<template>
    <Head title="Role & Hak Akses" />

    <div class="flex flex-col gap-6 p-4">
        <div
            class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
        >
            <div>
                <h1 class="text-lg font-semibold">Role & Hak Akses</h1>
                <p class="text-sm text-muted-foreground">
                    Atur halaman apa saja yang bisa dibuka tiap role, dan apa
                    yang boleh dilakukan di halaman itu. Satu pengguna bisa
                    punya beberapa role; hak aksesnya digabung.
                </p>
            </div>
            <Button v-if="can('roles.create')" as-child>
                <Link :href="RoleController.create.url()">
                    <Plus class="size-4" />
                    Buat Role
                </Link>
            </Button>
        </div>

        <div class="grid grid-cols-2 gap-4 sm:grid-cols-3">
            <StatTile label="Total Role" :value="roles.length" />
            <StatTile label="Role Kustom" :value="customRoleCount" />
            <StatTile label="Jenis Hak Akses" :value="totalPermissions" />
        </div>

        <div class="flex gap-1 self-start rounded-lg border p-1">
            <Button
                size="sm"
                :variant="tab === 'roles' ? 'secondary' : 'ghost'"
                @click="tab = 'roles'"
            >
                Daftar Role
            </Button>
            <Button
                size="sm"
                :variant="tab === 'matrix' ? 'secondary' : 'ghost'"
                @click="tab = 'matrix'"
            >
                Matriks Akses
            </Button>
        </div>

        <div
            v-if="tab === 'roles'"
            class="grid gap-4 md:grid-cols-2 xl:grid-cols-3"
        >
            <div
                v-for="role in roles"
                :key="role.id"
                class="flex flex-col gap-3 rounded-lg border border-sidebar-border/70 p-4 dark:border-sidebar-border"
            >
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <p class="font-medium">{{ role.name }}</p>
                        <p class="font-mono text-xs text-muted-foreground">
                            {{ role.slug }}
                        </p>
                    </div>
                    <div class="flex flex-wrap justify-end gap-1">
                        <Badge v-if="role.is_super_admin" variant="destructive">
                            <ShieldCheck class="size-3" />
                            Akses penuh
                        </Badge>
                        <Badge v-else-if="role.is_system" variant="secondary">
                            Bawaan sistem
                        </Badge>
                        <Badge v-else variant="outline">Kustom</Badge>
                    </div>
                </div>

                <p
                    v-if="role.description"
                    class="text-sm text-muted-foreground"
                >
                    {{ role.description }}
                </p>

                <div class="grid gap-1">
                    <div
                        class="flex justify-between text-xs text-muted-foreground"
                    >
                        <span>Hak akses</span>
                        <span>
                            {{ role.permissions.length }} /
                            {{ totalPermissions }}
                        </span>
                    </div>
                    <div class="h-1.5 overflow-hidden rounded-full bg-muted">
                        <div
                            class="h-full rounded-full bg-primary"
                            :style="{
                                width: `${(role.permissions.length / totalPermissions) * 100}%`,
                            }"
                        />
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-1 text-xs">
                    <Users class="size-3.5 text-muted-foreground" />
                    <span
                        v-if="role.users.length === 0"
                        class="text-muted-foreground"
                    >
                        Belum dipakai pengguna
                    </span>
                    <Badge
                        v-for="user in role.users.slice(0, MAX_USER_CHIPS)"
                        :key="user.id"
                        variant="outline"
                    >
                        {{ user.name }}
                    </Badge>
                    <span
                        v-if="role.users.length > MAX_USER_CHIPS"
                        class="text-muted-foreground"
                    >
                        +{{ role.users.length - MAX_USER_CHIPS }} lainnya
                    </span>
                </div>

                <div class="mt-auto flex justify-end gap-1 pt-1">
                    <Button as-child variant="outline" size="sm">
                        <Link :href="RoleController.edit.url(role.id)">
                            <template
                                v-if="
                                    !role.is_super_admin && can('roles.update')
                                "
                            >
                                <Pencil class="size-4" />
                                Atur Hak Akses
                            </template>
                            <template v-else>
                                <Eye class="size-4" />
                                Lihat
                            </template>
                        </Link>
                    </Button>
                    <Button
                        v-if="!role.is_system && can('roles.delete')"
                        variant="ghost"
                        size="icon-sm"
                        :disabled="role.users.length > 0"
                        :title="
                            role.users.length > 0
                                ? 'Masih dipakai pengguna'
                                : 'Hapus role'
                        "
                        @click="destroyRole(role)"
                    >
                        <Trash2 class="size-4" />
                    </Button>
                </div>
            </div>
        </div>

        <div v-else class="overflow-x-auto rounded-lg border">
            <table class="w-full text-left text-sm">
                <thead class="bg-muted/50">
                    <tr>
                        <th class="px-3 py-2 font-medium">Halaman</th>
                        <th
                            v-for="role in roles"
                            :key="role.id"
                            class="px-3 py-2 text-center font-medium whitespace-nowrap"
                        >
                            {{ role.name }}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <template v-for="group in catalog" :key="group.key">
                        <tr class="border-t bg-muted/20">
                            <td
                                :colspan="roles.length + 1"
                                class="px-3 py-1.5 text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                            >
                                {{ group.label }}
                            </td>
                        </tr>
                        <tr
                            v-for="module in group.modules"
                            :key="module.key"
                            class="border-t"
                        >
                            <td class="px-3 py-2">{{ module.label }}</td>
                            <td
                                v-for="role in roles"
                                :key="role.id"
                                class="px-3 py-2 text-center"
                                :title="grantedLabels(role, module)"
                            >
                                <template
                                    v-if="
                                        coverage(role, module).granted ===
                                        coverage(role, module).total
                                    "
                                >
                                    <Check
                                        class="mx-auto size-4 text-green-600 dark:text-green-500"
                                    />
                                </template>
                                <span
                                    v-else-if="
                                        coverage(role, module).granted > 0
                                    "
                                    class="text-xs text-amber-600 dark:text-amber-500"
                                >
                                    {{ coverage(role, module).granted }}/{{
                                        coverage(role, module).total
                                    }}
                                </span>
                                <span v-else class="text-muted-foreground"
                                    >–</span
                                >
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
            <p class="border-t px-3 py-2 text-xs text-muted-foreground">
                ✓ = semua aksi di halaman itu, angka = sebagian aksi (arahkan
                kursor untuk melihat rinciannya), – = tidak ada akses.
            </p>
        </div>
    </div>
</template>
