<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Menu } from '@lucide/vue';
import { computed } from 'vue';
import LandingController from '@/actions/App/Http/Controllers/LandingController';
import AuthenticatedSessionController from '@/actions/App/Http/Controllers/Portal/AuthenticatedSessionController';
import PortalInvoiceController from '@/actions/App/Http/Controllers/Portal/InvoiceController';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import ThemeToggle from '@/components/ThemeToggle.vue';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { NAV_LINKS } from '@/lib/landing';

const page = usePage();
const client = computed(() => page.props.auth.client);
const portalHref = computed(() =>
    client.value
        ? PortalInvoiceController.index()
        : AuthenticatedSessionController.create(),
);
</script>

<template>
    <header
        class="sticky top-0 z-40 border-b bg-background/95 backdrop-blur supports-backdrop-filter:bg-background/80"
    >
        <div
            class="mx-auto flex h-16 max-w-6xl items-center justify-between px-4 sm:px-6 lg:px-8"
        >
            <Link
                :href="LandingController.index()"
                class="flex items-center gap-2 rounded-md font-semibold text-net-ink focus-visible:ring-2 focus-visible:ring-net-deep focus-visible:outline-none dark:text-white"
            >
                <AppLogoIcon
                    class="size-7 fill-current text-net-deep dark:text-net-lime"
                />
                {{ page.props.name }}
            </Link>

            <nav
                class="hidden items-center gap-6 md:flex"
                aria-label="Navigasi utama"
            >
                <a
                    v-for="link in NAV_LINKS"
                    :key="link.href"
                    :href="link.href"
                    class="rounded text-sm text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-net-deep focus-visible:outline-none"
                >
                    {{ link.label }}
                </a>
            </nav>

            <div class="hidden items-center gap-2 md:flex">
                <ThemeToggle />
                <Button as-child variant="outline">
                    <Link :href="portalHref">
                        {{ client ? 'Tagihan Saya' : 'Masuk Pelanggan' }}
                    </Link>
                </Button>
            </div>

            <div class="flex items-center gap-1 md:hidden">
                <ThemeToggle />
                <Sheet>
                    <SheetTrigger as-child>
                        <Button variant="ghost" size="icon">
                            <Menu class="size-5" />
                            <span class="sr-only">Buka menu</span>
                        </Button>
                    </SheetTrigger>
                    <SheetContent side="right" class="w-72">
                        <SheetHeader>
                            <SheetTitle>{{ page.props.name }}</SheetTitle>
                        </SheetHeader>
                        <nav
                            class="flex flex-col gap-1 px-4"
                            aria-label="Navigasi utama"
                        >
                            <a
                                v-for="link in NAV_LINKS"
                                :key="link.href"
                                :href="link.href"
                                class="rounded-md px-3 py-2.5 text-sm text-muted-foreground hover:bg-muted hover:text-foreground"
                            >
                                {{ link.label }}
                            </a>
                            <Button as-child variant="outline" class="mt-3">
                                <Link :href="portalHref">
                                    {{
                                        client
                                            ? 'Tagihan Saya'
                                            : 'Masuk Pelanggan'
                                    }}
                                </Link>
                            </Button>
                        </nav>
                    </SheetContent>
                </Sheet>
            </div>
        </div>
    </header>
</template>
