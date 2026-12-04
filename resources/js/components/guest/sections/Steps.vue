<script setup lang="ts">
import type { SiteContent } from '@/lib/landing';

defineProps<{ site: SiteContent }>();

const steps = [
    {
        title: 'Kirim alamat lewat WhatsApp',
        description:
            'Sebutkan paket yang diinginkan dan kirim share lokasi rumah. Kami cek dulu apakah jaringan sudah sampai.',
    },
    {
        title: 'Teknisi datang memasang',
        description:
            'Kami atur jadwal pemasangan. Teknisi menarik kabel, memasang modem, dan mengetes koneksi di tempat.',
    },
    {
        title: 'Internet langsung dipakai',
        description:
            'Tagihan pertama baru keluar setelah pemasangan selesai. Setelah itu tagihan bisa dicek di portal pelanggan.',
    },
];
</script>

<template>
    <section
        id="cara"
        class="scroll-mt-16 bg-net-mist py-16 lg:py-20 dark:bg-neutral-950"
    >
        <div
            class="mx-auto grid max-w-6xl items-center gap-10 px-4 sm:px-6 lg:px-8"
            :class="site.steps_image ? 'lg:grid-cols-[1.2fr_1fr]' : ''"
        >
            <div>
                <h2
                    class="text-3xl font-bold tracking-tight text-net-ink dark:text-white"
                >
                    Cara daftar
                </h2>
                <ol class="mt-8 space-y-6">
                    <li
                        v-for="(step, index) in steps"
                        :key="step.title"
                        class="flex gap-4"
                    >
                        <span
                            class="flex size-8 shrink-0 items-center justify-center rounded-full bg-net-deep text-sm font-semibold text-white"
                        >
                            {{ index + 1 }}
                        </span>
                        <div>
                            <h3
                                class="font-semibold text-net-ink dark:text-white"
                            >
                                {{ step.title }}
                            </h3>
                            <p class="mt-1 text-net-ink/70 dark:text-white/70">
                                {{ step.description }}
                            </p>
                        </div>
                    </li>
                </ol>
            </div>

            <img
                v-if="site.steps_image"
                :src="site.steps_image"
                alt=""
                loading="lazy"
                class="aspect-[4/3] w-full rounded-xl object-cover"
            />
        </div>
    </section>
</template>
