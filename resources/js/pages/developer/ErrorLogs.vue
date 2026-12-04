<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { RefreshCw, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import ErrorLogController from '@/actions/App/Http/Controllers/Developer/ErrorLogController';
import ConfirmPasswordDialog from '@/components/ConfirmPasswordDialog.vue';
import DataTable from '@/components/data-view/DataTable.vue';
import StatTile from '@/components/data-view/StatTile.vue';
import LogEntryDetail from '@/components/developer/LogEntryDetail.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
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
import { confirmAction } from '@/composables/useConfirm';
import { usePasswordConfirmation } from '@/composables/usePasswordConfirmation';
import { usePermissions } from '@/composables/usePermissions';
import { index } from '@/routes/developer/error-logs';
import type { LogEntry } from '@/types/developer';

type LogFile = {
    name: string;
    size: number;
    modified_at: string;
};

const props = defineProps<{
    files: LogFile[];
    selectedFile: string | null;
    level: string | null;
    levels: string[];
    entries: LogEntry[];
    truncated: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Developer', href: index() },
            { title: 'Error Log', href: index() },
        ],
    },
});

const ALL_LEVELS = 'all';

const columns = [
    { key: 'datetime', label: 'Waktu', sortable: true, class: 'w-44' },
    { key: 'level', label: 'Level', sortable: true, class: 'w-28' },
    { key: 'message', label: 'Pesan' },
];

const levelVariant = (
    level: string,
): 'default' | 'secondary' | 'outline' | 'destructive' => {
    if (['emergency', 'alert', 'critical', 'error'].includes(level)) {
        return 'destructive';
    }

    if (level === 'warning') {
        return 'default';
    }

    return level === 'debug' ? 'outline' : 'secondary';
};

const errorCount = computed(
    () =>
        props.entries.filter((entry) =>
            ['emergency', 'alert', 'critical', 'error'].includes(entry.level),
        ).length,
);

const currentFile = computed(() =>
    props.files.find((file) => file.name === props.selectedFile),
);

function formatBytes(bytes: number): string {
    if (bytes < 1024) {
        return `${bytes} B`;
    }

    if (bytes < 1024 * 1024) {
        return `${(bytes / 1024).toFixed(1)} KB`;
    }

    return `${(bytes / 1024 / 1024).toFixed(1)} MB`;
}

function applyFilter(file: string | null, level: string | null) {
    router.get(
        index.url({
            query: {
                file: file ?? undefined,
                level: level && level !== ALL_LEVELS ? level : undefined,
            },
        }),
        {},
        { preserveScroll: true, preserveState: true },
    );
}

const selectedEntry = ref<LogEntry | null>(null);
const isDetailOpen = computed({
    get: () => selectedEntry.value !== null,
    set: (open: boolean) => {
        if (!open) {
            selectedEntry.value = null;
        }
    },
});

const {
    isDialogOpen: isConfirmOpen,
    withConfirmedPassword,
    handleConfirmed,
} = usePasswordConfirmation();

async function clearLog() {
    if (!props.selectedFile) {
        return;
    }

    if (
        !(await confirmAction({
            title: `Kosongkan isi file "${props.selectedFile}"?`,
            description: 'Seluruh isi file ini akan dihapus.',
            confirmLabel: 'Kosongkan',
            destructive: true,
        }))
    ) {
        return;
    }

    const file = props.selectedFile;

    withConfirmedPassword(() => {
        router.delete(ErrorLogController.destroy.url(), {
            data: { file },
            preserveScroll: true,
        });
    });
}

function refresh() {
    router.reload({ only: ['files', 'entries', 'truncated'] });
}
const { can } = usePermissions();
</script>

<template>
    <Head title="Error Log" />

    <div class="flex flex-col gap-6 p-4">
        <div
            class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
        >
            <div>
                <h1 class="text-lg font-semibold">Error Log</h1>
                <p class="text-sm text-muted-foreground">
                    Isi file log aplikasi (storage/logs). Klik baris untuk
                    melihat detail & stack trace. Hanya admin yang bisa
                    mengakses halaman ini.
                </p>
            </div>
            <div class="flex items-center gap-2">
                <Button variant="outline" @click="refresh">
                    <RefreshCw class="size-4" />
                    Muat Ulang
                </Button>
                <Button
                    v-if="can('developer.error_logs_delete')"
                    variant="destructive"
                    :disabled="!selectedFile"
                    @click="clearLog"
                >
                    <Trash2 class="size-4" />
                    Kosongkan
                </Button>
            </div>
        </div>

        <div class="flex flex-col gap-3 sm:flex-row">
            <Select
                :model-value="selectedFile ?? undefined"
                @update:model-value="
                    (value) => applyFilter(String(value), level)
                "
            >
                <SelectTrigger class="w-full sm:w-72">
                    <SelectValue placeholder="Pilih file log" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem
                        v-for="file in files"
                        :key="file.name"
                        :value="file.name"
                    >
                        {{ file.name }} ({{ formatBytes(file.size) }})
                    </SelectItem>
                </SelectContent>
            </Select>

            <Select
                :model-value="level ?? ALL_LEVELS"
                @update:model-value="
                    (value) => applyFilter(selectedFile, String(value))
                "
            >
                <SelectTrigger class="w-full sm:w-48">
                    <SelectValue placeholder="Semua level" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem :value="ALL_LEVELS">Semua level</SelectItem>
                    <SelectItem v-for="l in levels" :key="l" :value="l">
                        {{ l.toUpperCase() }}
                    </SelectItem>
                </SelectContent>
            </Select>
        </div>

        <div class="grid grid-cols-2 gap-4 sm:grid-cols-3">
            <StatTile label="Entri Ditampilkan" :value="entries.length" />
            <StatTile label="Error / Critical" :value="errorCount" />
            <StatTile
                label="Ukuran File"
                :value="currentFile ? formatBytes(currentFile.size) : '-'"
            />
        </div>

        <p v-if="truncated" class="text-xs text-muted-foreground">
            File log besar — hanya bagian terakhir (2 MB) yang dibaca. Maksimal
            500 entri terbaru yang ditampilkan.
        </p>

        <DataTable
            :columns="columns"
            :rows="entries"
            :row-key="(row) => row.id"
            search-placeholder="Cari pesan log..."
            :search-value="
                (row) =>
                    `${row.level} ${row.message} ${row.exception?.class ?? ''} ${row.exception?.file ?? ''}`
            "
            @row-click="(row) => (selectedEntry = row)"
        >
            <template #cell-datetime="{ row }">
                <span class="font-mono text-xs whitespace-nowrap">
                    {{ row.datetime }}
                </span>
            </template>
            <template #cell-level="{ row }">
                <Badge :variant="levelVariant(row.level)">
                    {{ row.level.toUpperCase() }}
                </Badge>
            </template>
            <template #cell-message="{ row }">
                <div class="cursor-pointer">
                    <span class="line-clamp-2 text-sm break-all">
                        {{ row.message }}
                    </span>
                    <span
                        v-if="row.exception"
                        class="font-mono text-[11px] break-all text-muted-foreground"
                    >
                        {{ row.exception.class }} · {{ row.exception.file }}:{{
                            row.exception.line
                        }}
                    </span>
                </div>
            </template>
            <template #empty>
                <p class="py-8 text-center text-sm text-muted-foreground">
                    Tidak ada entri log.
                </p>
            </template>
        </DataTable>

        <Dialog v-model:open="isDetailOpen">
            <DialogContent class="max-h-[90vh] overflow-hidden sm:max-w-4xl">
                <DialogHeader>
                    <DialogTitle>Detail Log</DialogTitle>
                    <DialogDescription>
                        Klik frame stack trace untuk melihat potongan source
                        code-nya.
                    </DialogDescription>
                </DialogHeader>
                <LogEntryDetail
                    v-if="selectedEntry"
                    :entry="selectedEntry"
                    :level-variant="levelVariant"
                />
            </DialogContent>
        </Dialog>

        <ConfirmPasswordDialog
            v-model:open="isConfirmOpen"
            @confirmed="handleConfirmed"
        />
    </div>
</template>
