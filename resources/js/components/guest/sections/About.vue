<script setup lang="ts">
import type { SiteContent } from '@/lib/landing';

defineProps<{ site: SiteContent }>();
</script>

<template>
    <section
        id="tentang"
        class="scroll-mt-16 bg-white py-16 lg:py-20 dark:bg-neutral-900"
    >
        <div
            class="mx-auto grid max-w-6xl items-center gap-10 px-4 sm:px-6 lg:px-8"
            :class="site.about_image ? 'lg:grid-cols-2' : ''"
        >
            <img
                v-if="site.about_image"
                :src="site.about_image"
                alt=""
                loading="lazy"
                class="aspect-[4/3] w-full rounded-xl object-cover"
            />
            <div class="max-w-2xl">
                <h2
                    class="text-3xl font-bold tracking-tight text-net-ink dark:text-white"
                >
                    {{ site.about_title }}
                </h2>
                <p
                    class="mt-4 text-lg whitespace-pre-line text-net-ink/75 dark:text-white/75"
                >
                    {{ site.about_body }}
                </p>
            </div>
        </div>
    </section>
</template>
