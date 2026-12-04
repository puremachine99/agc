<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { LogOut, MessageSquareWarning, UserRound } from '@lucide/vue';
import LandingController from '@/actions/App/Http/Controllers/LandingController';
import AuthenticatedSessionController from '@/actions/App/Http/Controllers/Portal/AuthenticatedSessionController';
import PortalComplaintController from '@/actions/App/Http/Controllers/Portal/ComplaintController';
import PortalInvoiceController from '@/actions/App/Http/Controllers/Portal/InvoiceController';
import ProfileController from '@/actions/App/Http/Controllers/Portal/ProfileController';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import ThemeToggle from '@/components/ThemeToggle.vue';
import { Button } from '@/components/ui/button';
import { Toaster } from '@/components/ui/sonner';

const page = usePage();
</script>

<template>
    <div class="flex min-h-svh flex-col bg-background">
        <header class="border-b">
            <div
                class="mx-auto flex h-16 max-w-4xl items-center justify-between px-4 sm:px-6"
            >
                <Link
                    :href="PortalInvoiceController.index()"
                    class="flex items-center gap-2 font-medium"
                >
                    <AppLogoIcon class="size-7 fill-current text-foreground" />
                    <span>{{ page.props.name }}</span>
                </Link>

                <div class="flex items-center gap-1">
                    <ThemeToggle />

                    <Button as-child variant="ghost" size="sm">
                        <Link :href="PortalComplaintController.index()">
                            <MessageSquareWarning class="size-4" />
                            Keluhan
                        </Link>
                    </Button>

                    <Button as-child variant="ghost" size="sm">
                        <Link :href="ProfileController.edit()">
                            <UserRound class="size-4" />
                            Profil
                        </Link>
                    </Button>

                    <Button as-child variant="ghost" size="sm">
                        <Link
                            :href="AuthenticatedSessionController.destroy()"
                            as="button"
                            method="post"
                        >
                            <LogOut class="size-4" />
                            Keluar
                        </Link>
                    </Button>
                </div>
            </div>
        </header>

        <main class="mx-auto w-full max-w-4xl flex-1 px-4 py-8 sm:px-6">
            <slot />
        </main>

        <footer class="border-t py-6">
            <p
                class="mx-auto max-w-4xl px-4 text-center text-xs text-muted-foreground sm:px-6"
            >
                <Link
                    :href="LandingController.index()"
                    class="hover:text-foreground"
                >
                    &larr; Kembali ke beranda
                </Link>
            </p>
        </footer>

        <Toaster />
    </div>
</template>
