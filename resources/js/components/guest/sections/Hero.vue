<script setup lang="ts">
import { MapPin, MessageCircle } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import type { SiteContent } from '@/lib/landing';
import { whatsappLink } from '@/lib/landing';

defineProps<{ site: SiteContent }>();
</script>

<template>
    <section id="hero" class="bg-net-mist dark:bg-neutral-950">
        <div
            class="mx-auto grid max-w-6xl items-center gap-10 px-4 py-14 sm:px-6 lg:px-8 lg:py-20"
            :class="site.hero_image ? 'lg:grid-cols-2' : ''"
        >
            <div class="flex max-w-xl flex-col items-start gap-5">
                <p
                    class="flex items-center gap-1.5 text-sm text-net-deep dark:text-net-lime"
                >
                    <MapPin class="size-4" aria-hidden="true" />
                    Melayani {{ site.service_area }}
                </p>
                <h1
                    class="text-4xl font-bold tracking-tight text-net-ink sm:text-5xl dark:text-white"
                >
                    {{ site.hero_title }}
                </h1>
                <p class="text-lg text-net-ink/75 dark:text-white/75">
                    {{ site.hero_subtitle }}
                </p>
                <div class="flex flex-wrap items-center gap-x-5 gap-y-3 pt-1">
                    <Button
                        as-child
                        size="lg"
                        class="bg-net-deep text-white hover:bg-net-ink"
                    >
                        <a
                            :href="
                                whatsappLink(
                                    site.whatsapp,
                                    'Halo, saya mau tanya soal pasang internet.',
                                )
                            "
                            target="_blank"
                            rel="noopener"
                        >
                            <MessageCircle class="size-4" aria-hidden="true" />
                            Tanya lewat WhatsApp
                        </a>
                    </Button>
                    <a
                        href="#paket"
                        class="rounded text-sm font-medium text-net-deep underline underline-offset-4 hover:text-net-ink dark:text-net-lime"
                    >
                        Lihat daftar harga
                    </a>
                </div>
                <p class="text-sm text-net-ink/60 dark:text-white/60">
                    CS buka {{ site.hours_days }}, {{ site.hours_time }}.
                </p>
            </div>

            <img
                v-if="site.hero_image"
                :src="site.hero_image"
                alt=""
                class="aspect-[4/3] w-full rounded-xl object-cover"
            />
        </div>
    </section>
</template>
