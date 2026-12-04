<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import ProfileController from '@/actions/App/Http/Controllers/Portal/ProfileController';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Label } from '@/components/ui/label';

defineProps<{
    client: {
        id: number;
        name: string;
        phone: string | null;
        email: string | null;
    };
    passwordRules: string;
}>();
</script>

<template>
    <Head title="Profil Saya" />

    <div class="space-y-8">
        <div>
            <h1 class="text-2xl font-bold tracking-tight">Profil Saya</h1>
            <p class="text-sm text-muted-foreground">
                Kelola informasi akun dan password Anda.
            </p>
        </div>

        <Card>
            <CardHeader>
                <CardTitle>Informasi Akun</CardTitle>
            </CardHeader>
            <CardContent class="grid gap-4 sm:grid-cols-2">
                <div>
                    <p class="text-xs text-muted-foreground">Nama</p>
                    <p class="font-medium">{{ client.name }}</p>
                </div>
                <div>
                    <p class="text-xs text-muted-foreground">Nomor HP</p>
                    <p class="font-medium">{{ client.phone ?? '-' }}</p>
                </div>
                <div>
                    <p class="text-xs text-muted-foreground">Email</p>
                    <p class="font-medium">{{ client.email ?? '-' }}</p>
                </div>
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle>Ubah Password</CardTitle>
            </CardHeader>
            <CardContent>
                <Form
                    v-bind="ProfileController.updatePassword.form()"
                    reset-on-success
                    :reset-on-error="[
                        'password',
                        'password_confirmation',
                        'current_password',
                    ]"
                    class="max-w-md space-y-6"
                    v-slot="{ errors, processing }"
                >
                    <div class="grid gap-2">
                        <Label for="current_password">Password Saat Ini</Label>
                        <PasswordInput
                            id="current_password"
                            name="current_password"
                            autocomplete="current-password"
                            placeholder="Password saat ini"
                        />
                        <InputError :message="errors.current_password" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="password">Password Baru</Label>
                        <PasswordInput
                            id="password"
                            name="password"
                            autocomplete="new-password"
                            placeholder="Password baru"
                            :passwordrules="passwordRules"
                        />
                        <InputError :message="errors.password" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="password_confirmation"
                            >Konfirmasi Password Baru</Label
                        >
                        <PasswordInput
                            id="password_confirmation"
                            name="password_confirmation"
                            autocomplete="new-password"
                            placeholder="Ulangi password baru"
                            :passwordrules="passwordRules"
                        />
                        <InputError :message="errors.password_confirmation" />
                    </div>

                    <Button :disabled="processing" type="submit">
                        Simpan Password
                    </Button>
                </Form>
            </CardContent>
        </Card>
    </div>
</template>
