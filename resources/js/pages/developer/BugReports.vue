<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    CheckCircle2,
    ExternalLink,
    RotateCcw,
    Trash2,
    UserRound,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import BugReportController from '@/actions/App/Http/Controllers/Developer/BugReportController';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { confirmAction } from '@/composables/useConfirm';
import { usePermissions } from '@/composables/usePermissions';
import { copyToClipboard } from '@/lib/clipboard';
import { index } from '@/routes/developer/bug-reports';

type BugReport = {
    id: number;
    note: string;
    url: string;
    page_component: string | null;
    user_agent: string | null;
    ip_address: string | null;
    context: Record<string, any>;
    status: 'open' | 'resolved';
    screenshot_url: string;
    /** Path of the screenshot on the server, for the Claude prompt. */
    screenshot_file: string;
    user: { id: number; name: string; email: string } | null;
    impersonator: { id: number; name: string } | null;
    resolver: { id: number; name: string } | null;
    resolved_at: string | null;
    created_at: string;
};

type StatusFilter = 'open' | 'resolved' | 'all';

const props = defineProps<{
    reports: BugReport[];
    status: StatusFilter;
    openCount: number;
    selectedId: number | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Developer', href: index() },
            { title: 'Laporan Error', href: index() },
        ],
    },
});

const { can } = usePermissions();

const filters: { value: StatusFilter; label: string }[] = [
    { value: 'open', label: 'Belum selesai' },
    { value: 'resolved', label: 'Selesai' },
    { value: 'all', label: 'Semua' },
];

function applyFilter(status: StatusFilter) {
    router.get(index.url({ query: { status } }), {}, { preserveScroll: true });
}

const selectedReportId = ref<number | null>(props.selectedId);
const selectedReport = computed(
    () =>
        props.reports.find((report) => report.id === selectedReportId.value) ??
        null,
);
const isDetailOpen = computed({
    get: () => selectedReport.value !== null,
    set: (open: boolean) => {
        if (!open) {
            selectedReportId.value = null;
        }
    },
});

// A notification link may point at a report outside the current filter.
watch(
    () => props.selectedId,
    (id) => {
        selectedReportId.value = id;
    },
);

function formatDateTime(value: string | null | undefined): string {
    if (!value) {
        return '-';
    }

    return new Date(value).toLocaleString('id-ID', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
    });
}

function pathOf(url: string): string {
    try {
        const parsed = new URL(url);

        return parsed.pathname + parsed.search;
    } catch {
        return url;
    }
}

function setStatus(report: BugReport, status: 'open' | 'resolved') {
    router.patch(
        BugReportController.update.url(report.id),
        { status },
        { preserveScroll: true },
    );
}

async function destroy(report: BugReport) {
    // The confirm dialog can't open on top of the detail dialog, so close
    // that first and bring it back if the user changes their mind.
    selectedReportId.value = null;

    const isConfirmed = await confirmAction({
        title: 'Hapus laporan ini?',
        description: 'Screenshot-nya ikut terhapus.',
        confirmLabel: 'Hapus',
        destructive: true,
    });

    if (!isConfirmed) {
        selectedReportId.value = report.id;

        return;
    }

    router.delete(BugReportController.destroy.url(report.id), {
        preserveScroll: true,
    });
}

/** Rows for the "Detail teknis" grid of the open report. */
const detailRows = computed<{ label: string; value: string }[]>(() => {
    const report = selectedReport.value;

    if (!report) {
        return [];
    }

    const account = report.context.account ?? {};
    const client = report.context.client ?? {};
    const route = report.context.route ?? {};
    const app = report.context.app ?? {};

    return [
        { label: 'Waktu lapor', value: formatDateTime(report.created_at) },
        {
            label: 'Jam di perangkat',
            value: client.reported_at
                ? `${formatDateTime(client.reported_at)} (${client.timezone ?? '?'})`
                : '-',
        },
        { label: 'URL', value: report.url },
        { label: 'Halaman (Inertia)', value: report.page_component ?? '-' },
        {
            label: 'Route',
            value: route.name ? `${route.name} → ${route.action}` : '-',
        },
        {
            label: 'User',
            value: account.name
                ? `${account.name} (#${account.id}) · ${account.email}`
                : '-',
        },
        { label: 'No. HP', value: account.phone ?? '-' },
        { label: 'Role', value: (account.roles ?? []).join(', ') || '-' },
        {
            label: 'Super admin',
            value: account.is_super_admin ? 'Ya' : 'Tidak',
        },
        {
            label: 'Jumlah hak akses',
            value: String(account.permissions_count ?? '-'),
        },
        {
            label: 'Profil sales / teknisi',
            value: `${account.has_sales_profile ? 'Ya' : 'Tidak'} / ${account.has_teknisi_profile ? 'Ya' : 'Tidak'}`,
        },
        {
            label: 'Impersonate oleh',
            value: account.impersonated_by
                ? `${account.impersonated_by.name} (#${account.impersonated_by.id})`
                : '-',
        },
        { label: 'IP', value: report.ip_address ?? '-' },
        { label: 'Browser', value: report.user_agent ?? '-' },
        {
            label: 'Layar / viewport',
            value: client.screen
                ? `${client.screen} / ${client.viewport} @${client.pixel_ratio}x`
                : '-',
        },
        {
            label: 'Bahasa / platform',
            value: client.language
                ? `${client.language} · ${client.platform}`
                : '-',
        },
        {
            label: 'Koneksi',
            value:
                client.online === undefined
                    ? '-'
                    : `${client.online ? 'Online' : 'Offline'}${client.connection?.type ? ` · ${client.connection.type}` : ''}`,
        },
        {
            label: 'Tema',
            value: client.color_scheme
                ? `${client.color_scheme} · ${client.color_theme ?? 'default'}`
                : '-',
        },
        {
            label: 'Mode aplikasi (PWA)',
            value: client.standalone ? 'Ya' : 'Tidak',
        },
        {
            label: 'Server',
            value: app.laravel
                ? `${app.environment} · Laravel ${app.laravel} · PHP ${app.php}`
                : '-',
        },
    ];
});

/**
 * The whole report as one Markdown brief, ready to paste into Claude Code
 * (which runs on this server, so it can open the screenshot file itself).
 * Contact details (e-mail, phone, IP) are left out on purpose.
 */
function buildClaudePrompt(report: BugReport): string {
    const account = report.context.account ?? {};
    const client = report.context.client ?? {};
    const route = report.context.route ?? {};
    const app = report.context.app ?? {};
    const lines: string[] = [
        `Tolong selidiki dan perbaiki Laporan Error #${report.id} dari aplikasi ini (Developer → Laporan Error). Cari penyebabnya di kode, jelaskan singkat, lalu perbaiki dan tambahkan test.`,
        '',
        '## Catatan user',
        report.note.trim(),
        '',
        '## Screenshot',
        `Buka file ini untuk melihat layar user: ${report.screenshot_file}`,
        '',
        '## Halaman',
        `- URL: ${report.url}`,
        `- Komponen Inertia: ${report.page_component ?? '-'}`,
        `- Route: ${route.name ? `${route.name} → ${route.action}` : '-'}`,
        `- Dilaporkan: ${formatDateTime(report.created_at)}`,
        '',
        '## User',
        `- ${account.name ?? report.user?.name ?? '-'} (#${account.id ?? report.user?.id ?? '-'})`,
        `- Role: ${(account.roles ?? []).join(', ') || '-'} · super admin: ${account.is_super_admin ? 'ya' : 'tidak'} · ${account.permissions_count ?? '?'} hak akses`,
        `- Profil sales / teknisi: ${account.has_sales_profile ? 'ya' : 'tidak'} / ${account.has_teknisi_profile ? 'ya' : 'tidak'}`,
    ];

    if (account.impersonated_by) {
        lines.push(
            `- Sedang di-impersonate oleh ${account.impersonated_by.name} (#${account.impersonated_by.id})`,
        );
    }

    lines.push(
        '',
        '## Perangkat',
        `- Browser: ${report.user_agent ?? '-'}`,
        `- Layar / viewport: ${client.screen ?? '-'} / ${client.viewport ?? '-'} @${client.pixel_ratio ?? '?'}x`,
        `- Tema: ${client.color_scheme ?? '-'} · ${client.color_theme ?? 'default'} · PWA: ${client.standalone ? 'ya' : 'tidak'}`,
        `- Server: ${app.environment ?? '-'} · Laravel ${app.laravel ?? '-'} · PHP ${app.php ?? '-'}`,
    );

    const serverErrors: any[] = report.context.server_errors ?? [];

    if (serverErrors.length > 0) {
        lines.push('', '## Error server (30 menit sebelum lapor)');

        for (const error of serverErrors) {
            lines.push(
                `- ${error.datetime} · ${error.level}${error.location ? ` · ${error.location}` : ''}`,
                `  ${error.exception ? `${error.exception}: ` : ''}${error.message}`,
            );
        }
    }

    const browserErrors: any[] = client.recent_errors ?? [];

    if (browserErrors.length > 0) {
        lines.push('', '## Error di browser (terakhir)');

        for (const error of browserErrors) {
            lines.push(`- ${error.at} · ${error.type}: ${error.message}`);

            if (error.detail) {
                lines.push(
                    '  ```',
                    `  ${String(error.detail).replaceAll('\n', '\n  ')}`,
                    '  ```',
                );
            }
        }
    }

    const navigations: any[] = client.recent_navigations ?? [];

    if (navigations.length > 0) {
        lines.push('', '## Halaman yang dibuka sebelumnya');

        for (const nav of navigations) {
            lines.push(`- ${nav.at} · ${pathOf(nav.url)}`);
        }
    }

    return lines.join('\n');
}

const SECRET_CLICKS = 5;
const SECRET_CLICK_WINDOW_MS = 1500;
let secretClicks = 0;
let secretClickTimer: ReturnType<typeof setTimeout> | undefined;

/** Clicking the dialog title five times in a row copies the Claude brief. */
function onTitleClick(report: BugReport) {
    clearTimeout(secretClickTimer);
    secretClicks += 1;

    if (secretClicks >= SECRET_CLICKS) {
        secretClicks = 0;
        void copyForClaude(report);

        return;
    }

    secretClickTimer = setTimeout(
        () => (secretClicks = 0),
        SECRET_CLICK_WINDOW_MS,
    );
}

async function copyForClaude(report: BugReport) {
    if (!(await copyToClipboard(buildClaudePrompt(report)))) {
        toast.error('Gagal menyalin ke clipboard.');

        return;
    }

    toast.success('Laporan disalin, tempel ke Claude Code.');
}

const rawContext = computed(() =>
    selectedReport.value
        ? JSON.stringify(selectedReport.value.context, null, 2)
        : '',
);
</script>

<template>
    <Head title="Laporan Error" />

    <div class="flex flex-col gap-6 p-4">
        <div>
            <h1 class="text-lg font-semibold">Laporan Error</h1>
            <p class="text-sm text-muted-foreground">
                Error yang dilaporkan user lewat tombol
                <span class="font-medium">Laporkan Error</span> (tombol merah
                melayang di pojok kanan bawah). Klik laporan untuk melihat
                screenshot dan detail teknisnya.
            </p>
        </div>

        <div class="flex flex-wrap gap-2">
            <Button
                v-for="filter in filters"
                :key="filter.value"
                size="sm"
                :variant="status === filter.value ? 'default' : 'outline'"
                @click="applyFilter(filter.value)"
            >
                {{ filter.label }}
                <Badge
                    v-if="filter.value === 'open' && openCount > 0"
                    variant="secondary"
                    class="ml-1"
                >
                    {{ openCount }}
                </Badge>
            </Button>
        </div>

        <div
            v-if="reports.length === 0"
            class="rounded-lg border border-dashed p-10 text-center text-sm text-muted-foreground"
        >
            Belum ada laporan.
        </div>

        <div v-else class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            <button
                v-for="report in reports"
                :key="report.id"
                type="button"
                class="flex flex-col overflow-hidden rounded-lg border bg-card text-left transition hover:border-primary/50 hover:shadow-sm"
                @click="selectedReportId = report.id"
            >
                <img
                    :src="report.screenshot_url"
                    alt="Screenshot"
                    loading="lazy"
                    class="h-40 w-full border-b bg-muted object-cover object-top"
                />
                <div class="flex flex-1 flex-col gap-2 p-3">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs text-muted-foreground">
                            #{{ report.id }} ·
                            {{ formatDateTime(report.created_at) }}
                        </span>
                        <Badge
                            :variant="
                                report.status === 'open'
                                    ? 'destructive'
                                    : 'secondary'
                            "
                        >
                            {{ report.status === 'open' ? 'Baru' : 'Selesai' }}
                        </Badge>
                    </div>
                    <p class="line-clamp-3 text-sm">{{ report.note }}</p>
                    <div
                        class="mt-auto flex flex-col gap-0.5 text-xs text-muted-foreground"
                    >
                        <span class="flex items-center gap-1">
                            <UserRound class="size-3" />
                            {{ report.user?.name ?? 'User terhapus' }}
                        </span>
                        <span class="truncate font-mono">{{
                            pathOf(report.url)
                        }}</span>
                    </div>
                </div>
            </button>
        </div>

        <Dialog v-model:open="isDetailOpen">
            <DialogContent
                v-if="selectedReport"
                class="max-h-[90vh] overflow-y-auto sm:max-w-4xl"
            >
                <DialogHeader>
                    <DialogTitle
                        class="select-none"
                        @click="onTitleClick(selectedReport)"
                    >
                        Laporan #{{ selectedReport.id }}
                    </DialogTitle>
                    <DialogDescription>
                        Dari
                        {{ selectedReport.user?.name ?? 'user terhapus' }} ·
                        {{ formatDateTime(selectedReport.created_at) }}
                        <template v-if="selectedReport.status === 'resolved'">
                            · Diselesaikan
                            {{ selectedReport.resolver?.name ?? '' }}
                            {{ formatDateTime(selectedReport.resolved_at) }}
                        </template>
                    </DialogDescription>
                </DialogHeader>

                <div class="grid gap-5">
                    <div class="rounded-md border bg-muted/40 p-3">
                        <p
                            class="mb-1 text-xs font-medium text-muted-foreground"
                        >
                            Catatan user
                        </p>
                        <p class="text-sm whitespace-pre-line">
                            {{ selectedReport.note }}
                        </p>
                    </div>

                    <a
                        :href="selectedReport.screenshot_url"
                        target="_blank"
                        rel="noopener"
                        class="block"
                    >
                        <img
                            :src="selectedReport.screenshot_url"
                            alt="Screenshot"
                            class="max-h-[60vh] w-full rounded-md border object-contain"
                        />
                    </a>

                    <div class="flex flex-wrap gap-2">
                        <Button as-child variant="outline" size="sm">
                            <a
                                :href="selectedReport.url"
                                target="_blank"
                                rel="noopener"
                            >
                                <ExternalLink class="size-4" />
                                Buka halaman
                            </a>
                        </Button>
                        <template v-if="can('developer.bug_reports_manage')">
                            <Button
                                v-if="selectedReport.status === 'open'"
                                size="sm"
                                @click="setStatus(selectedReport, 'resolved')"
                            >
                                <CheckCircle2 class="size-4" />
                                Tandai selesai
                            </Button>
                            <Button
                                v-else
                                variant="outline"
                                size="sm"
                                @click="setStatus(selectedReport, 'open')"
                            >
                                <RotateCcw class="size-4" />
                                Buka kembali
                            </Button>
                            <Button
                                variant="destructive"
                                size="sm"
                                @click="destroy(selectedReport)"
                            >
                                <Trash2 class="size-4" />
                                Hapus
                            </Button>
                        </template>
                    </div>

                    <section class="grid gap-2">
                        <h3 class="text-sm font-semibold">Detail teknis</h3>
                        <dl
                            class="grid grid-cols-1 gap-x-4 gap-y-1.5 text-sm sm:grid-cols-[12rem_1fr]"
                        >
                            <template
                                v-for="row in detailRows"
                                :key="row.label"
                            >
                                <dt class="text-muted-foreground">
                                    {{ row.label }}
                                </dt>
                                <dd class="font-mono text-xs break-all">
                                    {{ row.value }}
                                </dd>
                            </template>
                        </dl>
                    </section>

                    <section
                        v-if="selectedReport.context.server_errors?.length"
                        class="grid gap-2"
                    >
                        <h3 class="text-sm font-semibold">
                            Error server 30 menit sebelum lapor
                        </h3>
                        <ul class="grid gap-2">
                            <li
                                v-for="(error, i) in selectedReport.context
                                    .server_errors"
                                :key="i"
                                class="rounded-md border border-destructive/30 bg-destructive/5 p-2 text-xs"
                            >
                                <div class="text-muted-foreground">
                                    {{ error.datetime }} · {{ error.level }}
                                    <template v-if="error.location">
                                        · {{ error.location }}
                                    </template>
                                </div>
                                <div class="font-mono break-all">
                                    <span
                                        v-if="error.exception"
                                        class="font-semibold"
                                    >
                                        {{ error.exception }}:
                                    </span>
                                    {{ error.message }}
                                </div>
                            </li>
                        </ul>
                    </section>

                    <section
                        v-if="
                            selectedReport.context.client?.recent_errors?.length
                        "
                        class="grid gap-2"
                    >
                        <h3 class="text-sm font-semibold">
                            Error di browser (terakhir)
                        </h3>
                        <ul class="grid gap-2">
                            <li
                                v-for="(error, i) in selectedReport.context
                                    .client.recent_errors"
                                :key="i"
                                class="rounded-md border p-2 text-xs"
                            >
                                <div class="text-muted-foreground">
                                    {{ formatDateTime(error.at) }} ·
                                    {{ error.type }}
                                </div>
                                <div class="font-mono break-all">
                                    {{ error.message }}
                                </div>
                                <pre
                                    v-if="error.detail"
                                    class="mt-1 max-h-40 overflow-auto font-mono text-[11px] whitespace-pre-wrap text-muted-foreground"
                                    >{{ error.detail }}</pre>
                            </li>
                        </ul>
                    </section>

                    <section
                        v-if="
                            selectedReport.context.client?.recent_navigations
                                ?.length
                        "
                        class="grid gap-2"
                    >
                        <h3 class="text-sm font-semibold">
                            Halaman yang dibuka sebelumnya
                        </h3>
                        <ol class="grid gap-1 text-xs">
                            <li
                                v-for="(nav, i) in selectedReport.context.client
                                    .recent_navigations"
                                :key="i"
                                class="flex gap-2"
                            >
                                <span class="shrink-0 text-muted-foreground">
                                    {{ formatDateTime(nav.at) }}
                                </span>
                                <span class="font-mono break-all">
                                    {{ pathOf(nav.url) }}
                                </span>
                            </li>
                        </ol>
                    </section>

                    <details class="text-xs">
                        <summary class="cursor-pointer font-medium">
                            Data mentah (JSON)
                        </summary>
                        <pre
                            class="mt-2 max-h-80 overflow-auto rounded-md bg-muted p-3 font-mono text-[11px]"
                            >{{ rawContext }}</pre>
                    </details>
                </div>
            </DialogContent>
        </Dialog>
    </div>
</template>
