<script setup lang="ts">
import { ChevronDown } from '@lucide/vue';
import { computed } from 'vue';
import type { SiteContent } from '@/lib/landing';
import { formatWhatsapp } from '@/lib/landing';

const props = defineProps<{ site: SiteContent }>();

const faqs = computed(() => [
    {
        question: 'Bagaimana tahu rumah saya sudah terjangkau?',
        answer: `Kirim share lokasi rumah ke WhatsApp ${formatWhatsapp(props.site.whatsapp)}. Kami cek jarak ke titik jaringan terdekat dan kabari hasilnya.`,
    },
    {
        question: 'Bayar tagihannya bagaimana?',
        answer: 'Bisa online lewat portal pelanggan, atau tunai ke petugas penagihan kami yang datang ke rumah.',
    },
    {
        question: 'Kalau internet mati, lapor ke mana?',
        answer: 'Lapor lewat portal pelanggan atau WhatsApp. Teknisi akan menghubungi Anda dan datang ke lokasi kalau perlu.',
    },
    {
        question: 'Bisa pindah paket?',
        answer: 'Bisa naik atau turun paket. Hubungi CS untuk mengaturnya.',
    },
]);
</script>

<template>
    <section
        id="faq"
        class="scroll-mt-16 bg-white py-16 lg:py-20 dark:bg-neutral-900"
    >
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <h2
                class="text-3xl font-bold tracking-tight text-net-ink dark:text-white"
            >
                Pertanyaan umum
            </h2>

            <div
                class="mt-6 divide-y divide-net-ink/10 border-y border-net-ink/10 dark:divide-white/10 dark:border-white/10"
            >
                <details v-for="faq in faqs" :key="faq.question" class="group">
                    <summary
                        class="flex cursor-pointer list-none items-center justify-between gap-4 py-4 font-medium text-net-ink focus-visible:ring-2 focus-visible:ring-net-deep focus-visible:outline-none dark:text-white [&::-webkit-details-marker]:hidden"
                    >
                        {{ faq.question }}
                        <ChevronDown
                            class="size-5 shrink-0 text-net-ink/50 transition-transform group-open:rotate-180 motion-reduce:transition-none dark:text-white/50"
                            aria-hidden="true"
                        />
                    </summary>
                    <p class="pb-4 text-net-ink/75 dark:text-white/75">
                        {{ faq.answer }}
                    </p>
                </details>
            </div>
        </div>
    </section>
</template>
