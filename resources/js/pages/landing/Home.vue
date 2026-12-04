<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import About from '@/components/guest/sections/About.vue';
import Contact from '@/components/guest/sections/Contact.vue';
import Faq from '@/components/guest/sections/Faq.vue';
import Features from '@/components/guest/sections/Features.vue';
import Hero from '@/components/guest/sections/Hero.vue';
import Packages from '@/components/guest/sections/Packages.vue';
import Steps from '@/components/guest/sections/Steps.vue';
import type { SiteContent } from '@/lib/landing';

type Package = {
    id: number;
    name: string;
    speed_mbps: number | null;
    description: string | null;
    price: number;
};

defineProps<{
    site: SiteContent;
    packages: Package[];
}>();
</script>

<template>
    <Head title="Beranda">
        <meta name="description" :content="site.hero_subtitle" />
    </Head>

    <Hero :site="site" />
    <Packages :packages="packages" :site="site" />
    <Features />
    <About :site="site" />
    <Steps :site="site" />
    <Faq :site="site" />
    <Contact :site="site" />
</template>
