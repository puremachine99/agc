<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import LandingController from '@/actions/App/Http/Controllers/LandingController';
import AuthenticatedSessionController from '@/actions/App/Http/Controllers/Portal/AuthenticatedSessionController';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
</script>

<template>
    <Head title="Masuk Pelanggan" />

    <div
        class="mx-auto flex min-h-[70vh] max-w-md flex-col justify-center px-4 py-12"
    >
        <div class="mb-8 text-center">
            <h1 class="text-2xl font-bold tracking-tight">Masuk Pelanggan</h1>
            <p class="mt-2 text-sm text-muted-foreground">
                Masuk dengan nomor HP dan password Anda untuk melihat tagihan.
            </p>
        </div>

        <Form
            v-bind="AuthenticatedSessionController.store.form()"
            :reset-on-success="['password']"
            v-slot="{ errors, processing }"
            class="flex flex-col gap-6"
        >
            <div class="grid gap-2">
                <Label for="phone">Nomor HP</Label>
                <Input
                    id="phone"
                    type="text"
                    name="phone"
                    required
                    autofocus
                    autocomplete="username"
                    placeholder="08xxxxxxxxxx"
                />
                <InputError :message="errors.phone" />
            </div>

            <div class="grid gap-2">
                <Label for="password">Password</Label>
                <PasswordInput
                    id="password"
                    name="password"
                    required
                    autocomplete="current-password"
                    placeholder="Password"
                />
                <InputError :message="errors.password" />
            </div>

            <Button type="submit" class="w-full" :disabled="processing">
                <Spinner v-if="processing" />
                Masuk
            </Button>
        </Form>

        <p class="mt-8 text-center text-sm text-muted-foreground">
            <Link
                :href="LandingController.index()"
                class="hover:text-foreground"
            >
                &larr; Kembali ke beranda
            </Link>
        </p>
    </div>
</template>
