<script setup lang="ts">
import { formatRupiah } from '@/lib/format';
import type { SiteContent } from '@/lib/landing';
import { whatsappLink } from '@/lib/landing';

type Package = {
    id: number;
    name: string;
    speed_mbps: number | null;
    description: string | null;
    price: number;
};

const props = defineProps<{
    packages: Package[];
    site: SiteContent;
}>();

function orderLink(pkg: Package): string {
    return whatsappLink(
        props.site.whatsapp,
        `Halo, saya mau pasang paket ${pkg.name} (${formatRupiah(pkg.price)}/bulan). Alamat saya: `,
    );
}
</script>

<template>
    <section
        id="paket"
        class="scroll-mt-16 bg-white py-16 lg:py-20 dark:bg-neutral-900"
    >
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <h2
                class="text-3xl font-bold tracking-tight text-net-ink dark:text-white"
            >
                Paket dan harga
            </h2>
            <p class="mt-2 text-net-ink/70 dark:text-white/70">
                Harga per bulan. Tidak ada biaya tambahan di luar tagihan.
            </p>

            <div
                v-if="packages.length"
                class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-3"
            >
                <article
                    v-for="pkg in packages"
                    :key="pkg.id"
                    class="flex flex-col rounded-xl border border-net-ink/15 p-6 dark:border-white/15"
                >
                    <h3 class="font-semibold text-net-ink dark:text-white">
                        {{ pkg.name }}
                    </h3>
                    <p
                        v-if="pkg.speed_mbps"
                        class="text-sm text-net-ink/60 dark:text-white/60"
                    >
                        Kecepatan sampai {{ pkg.speed_mbps }} Mbps
                    </p>
                    <p
                        class="mt-4 text-3xl font-bold text-net-deep tabular-nums dark:text-net-lime"
                    >
                        {{ formatRupiah(pkg.price) }}
                        <span
                            class="text-sm font-normal text-net-ink/60 dark:text-white/60"
                            >/bulan</span
                        >
                    </p>
                    <p
                        v-if="pkg.description"
                        class="mt-3 text-sm text-net-ink/75 dark:text-white/75"
                    >
                        {{ pkg.description }}
                    </p>
                    <a
                        :href="orderLink(pkg)"
                        target="_blank"
                        rel="noopener"
                        class="mt-auto inline-flex pt-5 text-sm font-medium text-net-deep underline underline-offset-4 hover:text-net-ink dark:text-net-lime"
                    >
                        Pesan paket ini
                    </a>
                </article>
            </div>

            <p
                v-else
                class="mt-8 rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground"
            >
                Daftar paket sedang diperbarui. Silakan tanya harga lewat
                WhatsApp.
            </p>
        </div>
    </section>
</template>
