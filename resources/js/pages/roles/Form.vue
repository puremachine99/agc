<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, Lock, Search, ShieldCheck } from '@lucide/vue';
import { computed, ref } from 'vue';
import RoleController from '@/actions/App/Http/Controllers/RoleController';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { usePermissions } from '@/composables/usePermissions';
import { index } from '@/routes/roles';

type PermissionMeta = { label: string; description?: string };

type CatalogModule = {
    key: string;
    label: string;
    description: string;
    permissions: Record<string, PermissionMeta>;
};

type CatalogGroup = {
    key: string;
    label: string;
    modules: CatalogModule[];
};

type RoleData = {
    id: number;
    slug: string;
    name: string;
    description: string | null;
    is_system: boolean;
    is_super_admin: boolean;
    permissions: string[];
};

const props = defineProps<{
    role: RoleData | null;
    catalog: CatalogGroup[];
    grantablePermissions: string[];
    canEdit: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Role & Hak Akses', href: index() }],
    },
});

const { isSuperAdmin } = usePermissions();

const title = computed(() =>
    props.role ? `Role: ${props.role.name}` : 'Buat Role Baru',
);

const form = useForm({
    name: props.role?.name ?? '',
    description: props.role?.description ?? '',
    permissions: [...(props.role?.permissions ?? [])],
});

/** The slug is derived from the name, so its errors belong to the name field. */
const slugError = computed(
    () => (form.errors as Record<string, string | undefined>).slug,
);

const readOnly = computed(
    () => !props.canEdit || Boolean(props.role?.is_super_admin),
);

const grantable = computed(() => new Set(props.grantablePermissions));
const selected = computed(() => new Set(form.permissions));

const totalPermissions = computed(() =>
    props.catalog.reduce(
        (sum, group) =>
            sum +
            group.modules.reduce(
                (moduleSum, module) =>
                    moduleSum + Object.keys(module.permissions).length,
                0,
            ),
        0,
    ),
);

/** A user may only toggle permissions they hold themselves. */
function isLocked(permission: string): boolean {
    return (
        readOnly.value ||
        (!isSuperAdmin.value && !grantable.value.has(permission))
    );
}

function viewKey(module: CatalogModule): string | null {
    const key = `${module.key}.view`;

    return key in module.permissions ? key : null;
}

function setPermissions(next: Set<string>) {
    form.permissions = Object.values(props.catalog)
        .flatMap((group) => group.modules)
        .flatMap((module) => Object.keys(module.permissions))
        .filter((key) => next.has(key));
}

/**
 * Every action depends on its page's view permission: granting an action
 * grants the view, and revoking the view revokes every action of the page.
 */
function toggle(module: CatalogModule, permission: string, checked: boolean) {
    if (isLocked(permission)) {
        return;
    }

    const next = new Set(form.permissions);
    const view = viewKey(module);

    if (checked) {
        next.add(permission);

        if (view && permission !== view && !isLocked(view)) {
            next.add(view);
        }
    } else {
        next.delete(permission);

        if (view && permission === view) {
            for (const key of Object.keys(module.permissions)) {
                if (!isLocked(key)) {
                    next.delete(key);
                }
            }
        }
    }

    setPermissions(next);
}

function moduleState(module: CatalogModule): boolean | 'indeterminate' {
    const keys = Object.keys(module.permissions);
    const count = keys.filter((key) => selected.value.has(key)).length;

    if (count === 0) {
        return false;
    }

    return count === keys.length ? true : 'indeterminate';
}

function toggleModule(module: CatalogModule) {
    const next = new Set(form.permissions);
    const grantAll = moduleState(module) !== true;

    for (const key of Object.keys(module.permissions)) {
        if (isLocked(key)) {
            continue;
        }

        if (grantAll) {
            next.add(key);
        } else {
            next.delete(key);
        }
    }

    setPermissions(next);
}

function moduleCount(module: CatalogModule): string {
    const keys = Object.keys(module.permissions);

    return `${keys.filter((key) => selected.value.has(key)).length}/${keys.length}`;
}

function setAll(grant: boolean) {
    const next = new Set(form.permissions);

    for (const group of props.catalog) {
        for (const module of group.modules) {
            for (const key of Object.keys(module.permissions)) {
                if (isLocked(key)) {
                    continue;
                }

                if (grant) {
                    next.add(key);
                } else {
                    next.delete(key);
                }
            }
        }
    }

    setPermissions(next);
}

const search = ref('');

function matches(module: CatalogModule, group: CatalogGroup): boolean {
    const term = search.value.trim().toLowerCase();

    if (term === '') {
        return true;
    }

    const haystack = [
        group.label,
        module.label,
        module.description,
        ...Object.values(module.permissions).map((meta) => meta.label),
    ]
        .join(' ')
        .toLowerCase();

    return haystack.includes(term);
}

const visibleGroups = computed(() =>
    props.catalog
        .map((group) => ({
            ...group,
            modules: group.modules.filter((module) => matches(module, group)),
        }))
        .filter((group) => group.modules.length > 0),
);

function submit() {
    if (props.role) {
        form.put(RoleController.update.url(props.role.id), {
            preserveScroll: true,
        });
    } else {
        form.post(RoleController.store.url(), { preserveScroll: true });
    }
}
</script>

<template>
    <Head :title="title" />

    <form class="flex flex-col gap-6 p-4" @submit.prevent="submit">
        <div class="flex flex-col gap-3">
            <Link
                :href="index()"
                class="flex items-center gap-1 self-start text-sm text-muted-foreground hover:text-foreground"
            >
                <ArrowLeft class="size-4" />
                Kembali ke daftar role
            </Link>
            <div class="flex flex-wrap items-center gap-2">
                <h1 class="text-lg font-semibold">{{ title }}</h1>
                <Badge v-if="role?.is_super_admin" variant="destructive">
                    <ShieldCheck class="size-3" />
                    Akses penuh
                </Badge>
                <Badge v-else-if="role?.is_system" variant="secondary">
                    Bawaan sistem
                </Badge>
            </div>
        </div>

        <div
            v-if="role?.is_super_admin"
            class="rounded-lg border border-destructive/40 bg-destructive/5 p-3 text-sm"
        >
            Role ini selalu memiliki seluruh hak akses, termasuk fitur yang
            ditambahkan nanti, dan tidak bisa diubah. Buat role kustom jika
            butuh admin dengan akses terbatas.
        </div>
        <div
            v-else-if="!canEdit"
            class="rounded-lg border bg-muted/40 p-3 text-sm text-muted-foreground"
        >
            Anda hanya bisa melihat role ini.
        </div>
        <div
            v-else-if="!isSuperAdmin"
            class="rounded-lg border bg-muted/40 p-3 text-sm text-muted-foreground"
        >
            <Lock class="mr-1 inline size-3.5" />
            Hak akses yang terkunci tidak Anda miliki sendiri, jadi tidak bisa
            Anda berikan atau cabut.
        </div>
        <div
            v-if="role?.is_system && !role.is_super_admin && canEdit"
            class="rounded-lg border bg-muted/40 p-3 text-sm text-muted-foreground"
        >
            Role bawaan tidak bisa dihapus. Pengguna dengan role
            <span class="font-medium">{{ role.name }}</span>
            <template
                v-if="role.slug === 'sales' || role.slug === 'sales_referral'"
            >
                juga otomatis dibuatkan profil sales. Role Sales / Sales
                Referral berpindah sendiri: sales yang punya kepala jadi Sales
                Referral, yang tidak punya kepala jadi Sales.
            </template>
            <template v-else-if="role.slug === 'teknisi'">
                juga otomatis dibuatkan profil teknisi.
            </template>
            <template v-else>tetap bisa diatur hak aksesnya.</template>
        </div>

        <div class="grid gap-4 md:grid-cols-2">
            <div class="grid gap-2">
                <Label for="name">Nama Role</Label>
                <Input
                    id="name"
                    v-model="form.name"
                    :disabled="readOnly"
                    placeholder="contoh: Kasir"
                    required
                />
                <p v-if="role" class="text-xs text-muted-foreground">
                    Kode: <span class="font-mono">{{ role.slug }}</span>
                </p>
                <InputError :message="form.errors.name ?? slugError" />
            </div>
            <div class="grid gap-2">
                <Label for="description">Deskripsi</Label>
                <Input
                    id="description"
                    v-model="form.description"
                    :disabled="readOnly"
                    placeholder="Tugas role ini, misalnya: menerima pembayaran di kantor"
                />
                <InputError :message="form.errors.description" />
            </div>
        </div>

        <div class="flex flex-col gap-3">
            <div
                class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between"
            >
                <div>
                    <h2 class="font-medium">Hak Akses</h2>
                    <p class="text-sm text-muted-foreground">
                        {{ form.permissions.length }} dari
                        {{ totalPermissions }} dipilih. Centang "Buka halaman"
                        agar menu muncul; aksi lain otomatis ikut mencentangnya.
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <div class="relative">
                        <Search
                            class="absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                        />
                        <Input
                            v-model="search"
                            class="w-56 pl-8"
                            placeholder="Cari halaman / aksi"
                        />
                    </div>
                    <template v-if="!readOnly">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="setAll(true)"
                        >
                            Pilih semua
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="setAll(false)"
                        >
                            Kosongkan
                        </Button>
                    </template>
                </div>
            </div>
            <InputError :message="form.errors.permissions" />

            <p
                v-if="visibleGroups.length === 0"
                class="rounded-lg border p-6 text-center text-sm text-muted-foreground"
            >
                Tidak ada halaman yang cocok dengan "{{ search }}".
            </p>

            <section
                v-for="group in visibleGroups"
                :key="group.key"
                class="flex flex-col gap-2"
            >
                <h3
                    class="text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                >
                    {{ group.label }}
                </h3>
                <div class="grid gap-3 lg:grid-cols-2">
                    <div
                        v-for="module in group.modules"
                        :key="module.key"
                        class="rounded-lg border border-sidebar-border/70 dark:border-sidebar-border"
                    >
                        <div
                            class="flex items-start justify-between gap-3 border-b bg-muted/30 px-3 py-2"
                        >
                            <label
                                class="flex items-start gap-2"
                                :class="readOnly ? '' : 'cursor-pointer'"
                            >
                                <Checkbox
                                    class="mt-0.5"
                                    :model-value="moduleState(module)"
                                    :disabled="readOnly"
                                    @update:model-value="toggleModule(module)"
                                />
                                <span>
                                    <span class="block text-sm font-medium">
                                        {{ module.label }}
                                    </span>
                                    <span
                                        class="block text-xs text-muted-foreground"
                                    >
                                        {{ module.description }}
                                    </span>
                                </span>
                            </label>
                            <span
                                class="shrink-0 text-xs text-muted-foreground tabular-nums"
                            >
                                {{ moduleCount(module) }}
                            </span>
                        </div>
                        <ul class="divide-y">
                            <li
                                v-for="(meta, key) in module.permissions"
                                :key="key"
                            >
                                <label
                                    class="flex items-start gap-2 px-3 py-2"
                                    :class="
                                        isLocked(String(key))
                                            ? 'opacity-70'
                                            : 'cursor-pointer hover:bg-muted/30'
                                    "
                                >
                                    <Checkbox
                                        class="mt-0.5"
                                        :model-value="selected.has(String(key))"
                                        :disabled="isLocked(String(key))"
                                        @update:model-value="
                                            (checked) =>
                                                toggle(
                                                    module,
                                                    String(key),
                                                    checked === true,
                                                )
                                        "
                                    />
                                    <span class="min-w-0 flex-1">
                                        <span class="block text-sm">
                                            {{ meta.label }}
                                            <Lock
                                                v-if="
                                                    !readOnly &&
                                                    isLocked(String(key))
                                                "
                                                class="ml-1 inline size-3 text-muted-foreground"
                                            />
                                        </span>
                                        <span
                                            v-if="meta.description"
                                            class="block text-xs text-muted-foreground"
                                        >
                                            {{ meta.description }}
                                        </span>
                                    </span>
                                    <span
                                        class="hidden font-mono text-[10px] text-muted-foreground sm:block"
                                    >
                                        {{ key }}
                                    </span>
                                </label>
                            </li>
                        </ul>
                    </div>
                </div>
            </section>
        </div>

        <div
            v-if="!readOnly"
            class="sticky bottom-0 -mx-4 flex items-center justify-end gap-2 border-t bg-background/95 px-4 py-3 backdrop-blur"
        >
            <span class="mr-auto text-sm text-muted-foreground">
                {{ form.permissions.length }} hak akses dipilih
            </span>
            <Button as-child variant="secondary" type="button">
                <Link :href="index()">Batal</Link>
            </Button>
            <Button type="submit" :disabled="form.processing">
                <Spinner v-if="form.processing" />
                {{ role ? 'Simpan Perubahan' : 'Buat Role' }}
            </Button>
        </div>
    </form>
</template>
