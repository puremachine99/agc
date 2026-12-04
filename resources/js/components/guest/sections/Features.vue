<script setup lang="ts">
import { Gauge, Headset, ShieldCheck, Wallet } from '@lucide/vue';

const features = [
    {
        icon: Gauge,
        title: 'Kabel fiber sampai ke rumah',
        description:
            'Koneksi tidak gampang turun waktu ramai dipakai, misalnya malam hari.',
    },
    {
        icon: Wallet,
        title: 'Tagihan sesuai paket',
        description:
            'Yang dibayar tiap bulan sama dengan harga paket. Tidak ada biaya tersembunyi.',
    },
    {
        icon: Headset,
        title: 'Teknisi dari daerah sendiri',
        description:
            'Kalau ada gangguan, teknisi bisa datang ke lokasi tanpa menunggu berhari-hari.',
    },
    {
        icon: ShieldCheck,
        title: 'Bayar dari HP',
        description:
            'Cek dan bayar tagihan lewat portal pelanggan, atau bayar tunai ke petugas kami.',
    },
];
</script>

<template>
    <section
        id="keunggulan"
        class="scroll-mt-16 bg-net-mist py-16 lg:py-20 dark:bg-neutral-950"
    >
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <h2
                class="text-3xl font-bold tracking-tight text-net-ink dark:text-white"
            >
                Yang Anda dapat
            </h2>

            <ul class="mt-8 grid gap-x-10 gap-y-8 sm:grid-cols-2">
                <li
                    v-for="feature in features"
                    :key="feature.title"
                    class="flex gap-4"
                >
                    <component
                        :is="feature.icon"
                        class="mt-0.5 size-6 shrink-0 text-net-deep dark:text-net-lime"
                        aria-hidden="true"
                    />
                    <div>
                        <h3 class="font-semibold text-net-ink dark:text-white">
                            {{ feature.title }}
                        </h3>
                        <p class="mt-1 text-net-ink/70 dark:text-white/70">
                            {{ feature.description }}
                        </p>
                    </div>
                </li>
            </ul>
        </div>
    </section>
</template>
