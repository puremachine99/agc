<script setup lang="ts">
import { Clock, Mail, MapPin, MessageCircle } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import type { SiteContent } from '@/lib/landing';
import { formatWhatsapp, whatsappLink } from '@/lib/landing';

defineProps<{ site: SiteContent }>();
</script>

<template>
    <section
        id="kontak"
        class="scroll-mt-16 bg-net-deep py-16 text-white lg:py-20"
    >
        <div
            class="mx-auto grid max-w-6xl gap-10 px-4 sm:px-6 lg:grid-cols-2 lg:px-8"
        >
            <div>
                <h2 class="text-3xl font-bold tracking-tight">
                    Mau pasang, atau tanya dulu?
                </h2>
                <p class="mt-3 max-w-md text-white/80">
                    Chat saja. Sebutkan alamat Anda, nanti kami bantu cek
                    jaringan dan pilihkan paket yang pas.
                </p>
                <Button
                    as-child
                    size="lg"
                    class="mt-6 bg-net-lime text-net-ink hover:bg-net-lime/90"
                >
                    <a
                        :href="
                            whatsappLink(
                                site.whatsapp,
                                'Halo, saya mau pasang internet.',
                            )
                        "
                        target="_blank"
                        rel="noopener"
                    >
                        <MessageCircle class="size-4" aria-hidden="true" />
                        Chat WhatsApp
                    </a>
                </Button>
            </div>

            <dl class="grid gap-5 text-white/85 sm:grid-cols-2">
                <div class="flex gap-3">
                    <MessageCircle
                        class="mt-0.5 size-5 shrink-0 text-net-lime"
                        aria-hidden="true"
                    />
                    <div>
                        <dt class="text-sm text-white/60">WhatsApp</dt>
                        <dd>
                            <a
                                :href="whatsappLink(site.whatsapp)"
                                target="_blank"
                                rel="noopener"
                                class="hover:underline"
                                >{{ formatWhatsapp(site.whatsapp) }}</a
                            >
                        </dd>
                    </div>
                </div>
                <div v-if="site.email" class="flex gap-3">
                    <Mail
                        class="mt-0.5 size-5 shrink-0 text-net-lime"
                        aria-hidden="true"
                    />
                    <div>
                        <dt class="text-sm text-white/60">Email</dt>
                        <dd>
                            <a
                                :href="`mailto:${site.email}`"
                                class="break-all hover:underline"
                                >{{ site.email }}</a
                            >
                        </dd>
                    </div>
                </div>
                <div class="flex gap-3">
                    <Clock
                        class="mt-0.5 size-5 shrink-0 text-net-lime"
                        aria-hidden="true"
                    />
                    <div>
                        <dt class="text-sm text-white/60">Jam buka CS</dt>
                        <dd>{{ site.hours_days }}, {{ site.hours_time }}</dd>
                    </div>
                </div>
                <div class="flex gap-3">
                    <MapPin
                        class="mt-0.5 size-5 shrink-0 text-net-lime"
                        aria-hidden="true"
                    />
                    <div>
                        <dt class="text-sm text-white/60">
                            {{ site.address ? 'Kantor' : 'Area layanan' }}
                        </dt>
                        <dd>{{ site.address || site.service_area }}</dd>
                    </div>
                </div>
            </dl>
        </div>
    </section>
</template>
