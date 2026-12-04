<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';

const props = defineProps<{
    status: number;
}>();

const messages: Record<number, { title: string; description: string }> = {
    403: {
        title: 'Tidak Punya Akses',
        description: 'Kamu tidak punya izin untuk membuka halaman ini.',
    },
    404: {
        title: 'Halaman Tidak Ditemukan',
        description: 'Halaman yang kamu cari tidak ada atau sudah dipindahkan.',
    },
    419: {
        title: 'Sesi Berakhir',
        description: 'Halaman ini sudah kedaluwarsa, silakan muat ulang dan coba lagi.',
    },
    500: {
        title: 'Terjadi Kesalahan',
        description: 'Ada masalah di server kami. Coba lagi beberapa saat lagi.',
    },
    503: {
        title: 'Sedang Pemeliharaan',
        description: 'Aplikasi sedang dalam pemeliharaan singkat. Coba lagi sebentar lagi.',
    },
};

const content = messages[props.status] ?? {
    title: 'Terjadi Kesalahan',
    description: 'Sesuatu tidak berjalan sebagaimana mestinya.',
};
</script>

<template>
    <Head :title="content.title" />

    <div class="flex min-h-screen flex-col items-center justify-center gap-4 p-4 text-center">
        <p class="text-sm font-medium text-muted-foreground">{{ status }}</p>
        <h1 class="text-2xl font-semibold">{{ content.title }}</h1>
        <p class="max-w-sm text-sm text-muted-foreground">{{ content.description }}</p>
        <Button as-child class="mt-2">
            <Link :href="dashboard()">Kembali ke Dashboard</Link>
        </Button>
    </div>
</template>
