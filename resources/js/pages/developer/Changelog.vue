<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { index } from '@/routes/developer/changelog';

defineProps<{
    months: { key: string; label: string }[];
    selected: string | null;
    html: string | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Developer', href: index() },
            { title: 'Changelog', href: index() },
        ],
    },
});
</script>

<template>
    <Head title="Changelog" />

    <div class="flex flex-col gap-6 p-4">
        <div>
            <h1 class="text-lg font-semibold">Changelog</h1>
            <p class="text-sm text-muted-foreground">
                Laporan & catatan perubahan aplikasi per bulan: fitur baru,
                pembaruan, perbaikan bug, dan hal yang perlu ditindaklanjuti.
            </p>
        </div>

        <div class="flex flex-col gap-6 lg:flex-row">
            <nav
                class="flex gap-2 overflow-x-auto lg:w-48 lg:shrink-0 lg:flex-col"
            >
                <Link
                    v-for="month in months"
                    :key="month.key"
                    :href="index.url({ query: { month: month.key } })"
                    preserve-scroll
                    class="rounded-md px-3 py-2 text-sm whitespace-nowrap transition-colors"
                    :class="
                        month.key === selected
                            ? 'bg-primary font-medium text-primary-foreground'
                            : 'text-muted-foreground hover:bg-muted'
                    "
                >
                    {{ month.label }}
                </Link>
            </nav>

            <!-- Rendered server-side from dev/*.md with raw HTML stripped. -->
            <article
                v-if="html"
                class="changelog min-w-0 flex-1 rounded-lg border p-4 sm:p-6"
                v-html="html"
            />
            <p v-else class="text-sm text-muted-foreground">
                Belum ada changelog. Tambahkan file seperti
                <code>dev/2026nov.md</code>.
            </p>
        </div>
    </div>
</template>

<style scoped>
.changelog :deep(h1) {
    font-size: 1.375rem;
    font-weight: 700;
    margin-bottom: 0.75rem;
}
.changelog :deep(h2) {
    font-size: 1.125rem;
    font-weight: 600;
    margin-top: 1.75rem;
    margin-bottom: 0.5rem;
}
.changelog :deep(h3) {
    font-size: 1rem;
    font-weight: 600;
    margin-top: 1.25rem;
    margin-bottom: 0.375rem;
}
.changelog :deep(p) {
    margin: 0.5rem 0;
    line-height: 1.6;
}
.changelog :deep(ul) {
    list-style: disc;
    padding-left: 1.25rem;
    margin: 0.5rem 0;
}
.changelog :deep(li) {
    margin: 0.25rem 0;
    line-height: 1.55;
}
.changelog :deep(hr) {
    margin: 1.5rem 0;
    border-color: var(--border);
}
.changelog :deep(code) {
    font-family: ui-monospace, monospace;
    font-size: 0.85em;
    background: var(--muted);
    padding: 0.1rem 0.3rem;
    border-radius: 0.25rem;
}
.changelog :deep(table) {
    width: 100%;
    margin: 0.75rem 0;
    border-collapse: collapse;
    font-size: 0.875rem;
    display: block;
    overflow-x: auto;
}
.changelog :deep(th),
.changelog :deep(td) {
    border: 1px solid var(--border);
    padding: 0.4rem 0.75rem;
    text-align: left;
}
.changelog :deep(th) {
    background: var(--muted);
    font-weight: 600;
}
.changelog :deep(a) {
    text-decoration: underline;
}
</style>
