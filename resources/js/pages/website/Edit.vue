<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { ExternalLink, ImagePlus, Trash2, Undo2 } from '@lucide/vue';
import { computed, onBeforeUnmount, reactive, ref } from 'vue';
import WebsiteSettingController from '@/actions/App/Http/Controllers/WebsiteSettingController';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { usePermissions } from '@/composables/usePermissions';
import { formatRupiah } from '@/lib/format';
import { landing } from '@/routes';
import { edit } from '@/routes/website';

type Content = {
    whatsapp: string;
    email: string | null;
    address: string | null;
    service_area: string;
    hours_days: string;
    hours_time: string;
    hero_title: string;
    hero_subtitle: string;
    about_title: string;
    about_body: string;
    hero_image: string | null;
    about_image: string | null;
    steps_image: string | null;
};

type LandingPackage = {
    id: number;
    name: string;
    speed_mbps: number | null;
    price: number;
    sales: string[];
    visible: boolean;
};

type ImageField = 'hero_image' | 'about_image' | 'steps_image';

type Branding = {
    name: string | null;
    defaultName: string;
    logo: string | null;
};

const props = defineProps<{
    content: Content;
    packages: LandingPackage[];
    imageFields: Record<ImageField, string>;
    branding: Branding;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Website', href: edit() }],
    },
});

const shownPackageIds = ref(
    props.packages.filter((pkg) => pkg.visible).map((pkg) => pkg.id),
);

const { can } = usePermissions();
const canUpdate = computed(() => can('website.update'));

const textareaClass =
    'flex w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm dark:bg-input/30';

/** Per photo slot: a picked-but-unsaved file preview, or a pending removal. */
const images = reactive(
    Object.fromEntries(
        (Object.keys(props.imageFields) as ImageField[]).map((field) => [
            field,
            { preview: null as string | null, remove: false },
        ]),
    ) as Record<ImageField, { preview: string | null; remove: boolean }>,
);

function shownImage(field: ImageField): string | null {
    if (images[field].preview) {
        return images[field].preview;
    }

    return images[field].remove ? null : props.content[field];
}

function onFileChange(field: ImageField, event: Event) {
    const file = (event.target as HTMLInputElement).files?.[0];

    if (images[field].preview) {
        URL.revokeObjectURL(images[field].preview);
    }

    images[field].preview = file ? URL.createObjectURL(file) : null;
    images[field].remove = false;
}

/** The app logo: a picked-but-unsaved file preview, or a pending removal. */
const logo = reactive({ preview: null as string | null, remove: false });

const shownLogo = computed(
    () => logo.preview ?? (logo.remove ? null : props.branding.logo),
);

function onLogoChange(event: Event) {
    const file = (event.target as HTMLInputElement).files?.[0];

    if (logo.preview) {
        URL.revokeObjectURL(logo.preview);
    }

    logo.preview = file ? URL.createObjectURL(file) : null;
    logo.remove = false;
}

/** Bumped after saving so the file pickers forget the uploaded files. */
const fileInputsKey = ref(0);

function resetImages() {
    fileInputsKey.value++;

    if (logo.preview) {
        URL.revokeObjectURL(logo.preview);
    }

    logo.preview = null;
    logo.remove = false;

    for (const field of Object.keys(images) as ImageField[]) {
        if (images[field].preview) {
            URL.revokeObjectURL(images[field].preview);
        }

        images[field] = { preview: null, remove: false };
    }
}

onBeforeUnmount(resetImages);
</script>

<template>
    <Head title="Website" />

    <div class="mx-auto flex w-full max-w-4xl flex-col gap-6 p-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-lg font-semibold">Website</h1>
                <p class="text-sm text-muted-foreground">
                    Nama dan logo aplikasi, serta kontak, teks, dan foto yang
                    tampil di halaman depan.
                </p>
            </div>
            <Button as-child variant="outline">
                <a :href="landing().url" target="_blank" rel="noopener">
                    <ExternalLink class="size-4" />
                    Lihat website
                </a>
            </Button>
        </div>

        <Form
            v-bind="WebsiteSettingController.update.form()"
            v-slot="{ errors, processing }"
            class="flex flex-col gap-6"
            @success="resetImages"
        >
            <fieldset
                :disabled="!canUpdate"
                class="flex flex-col gap-6 disabled:opacity-80"
            >
                <section class="rounded-xl border p-5">
                    <h2 class="font-semibold">Identitas aplikasi</h2>
                    <p class="text-sm text-muted-foreground">
                        Berlaku di seluruh aplikasi: menu samping, halaman
                        login, portal pelanggan, halaman depan, judul tab
                        browser, dan notifikasi.
                    </p>
                    <div class="mt-4 grid gap-5 sm:grid-cols-[1fr_auto]">
                        <div class="grid content-start gap-2">
                            <Label for="app_name">Nama aplikasi</Label>
                            <Input
                                id="app_name"
                                name="app_name"
                                maxlength="60"
                                :placeholder="branding.defaultName"
                                :default-value="branding.name ?? ''"
                            />
                            <p class="text-xs text-muted-foreground">
                                Kosongkan untuk memakai nama bawaan ({{
                                    branding.defaultName
                                }}).
                            </p>
                            <InputError :message="errors.app_name" />
                        </div>
                        <div class="flex flex-col gap-2 sm:w-56">
                            <Label for="app_logo">Logo</Label>
                            <div class="flex items-center gap-3">
                                <div
                                    class="flex size-16 shrink-0 items-center justify-center overflow-hidden rounded-lg border bg-muted/40"
                                >
                                    <img
                                        v-if="shownLogo"
                                        :src="shownLogo"
                                        alt="Logo aplikasi"
                                        class="size-full object-contain"
                                    />
                                    <AppLogoIcon
                                        v-else
                                        built-in
                                        class="size-8 fill-current text-muted-foreground"
                                    />
                                </div>
                                <p class="text-xs text-muted-foreground">
                                    PNG, JPG, atau WEBP persegi, maksimal 2 MB.
                                    Juga dipakai sebagai ikon tab browser.
                                </p>
                            </div>
                            <input
                                id="app_logo"
                                :key="`app_logo-${fileInputsKey}`"
                                name="app_logo"
                                type="file"
                                accept="image/jpeg,image/png,image/webp"
                                class="block w-full text-xs file:mr-2 file:rounded-md file:border-0 file:bg-secondary file:px-2.5 file:py-1.5 file:text-xs file:font-medium"
                                @change="onLogoChange"
                            />
                            <input
                                v-if="logo.remove"
                                type="hidden"
                                name="remove_app_logo"
                                value="1"
                            />
                            <Button
                                v-if="branding.logo && !logo.preview"
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="w-fit"
                                @click="logo.remove = !logo.remove"
                            >
                                <template v-if="logo.remove">
                                    <Undo2 class="size-4" />
                                    Batal hapus
                                </template>
                                <template v-else>
                                    <Trash2 class="size-4" />
                                    Pakai logo bawaan
                                </template>
                            </Button>
                            <InputError :message="errors.app_logo" />
                        </div>
                    </div>
                </section>

                <section class="rounded-xl border p-5">
                    <h2 class="font-semibold">Kontak</h2>
                    <p class="text-sm text-muted-foreground">
                        Dipakai untuk semua tombol WhatsApp dan bagian kontak.
                    </p>
                    <div class="mt-4 grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="whatsapp">Nomor WhatsApp</Label>
                            <Input
                                id="whatsapp"
                                name="whatsapp"
                                type="tel"
                                inputmode="tel"
                                placeholder="081234567890"
                                :default-value="content.whatsapp"
                                required
                            />
                            <InputError :message="errors.whatsapp" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="email">Email</Label>
                            <Input
                                id="email"
                                name="email"
                                type="email"
                                :default-value="content.email ?? ''"
                            />
                            <InputError :message="errors.email" />
                        </div>
                        <div class="grid gap-2 sm:col-span-2">
                            <Label for="address">Alamat kantor</Label>
                            <Input
                                id="address"
                                name="address"
                                placeholder="Boleh dikosongkan"
                                :default-value="content.address ?? ''"
                            />
                            <InputError :message="errors.address" />
                        </div>
                        <div class="grid gap-2 sm:col-span-2">
                            <Label for="service_area">Area layanan</Label>
                            <Input
                                id="service_area"
                                name="service_area"
                                placeholder="mis. Kabupaten Blitar dan sekitarnya"
                                :default-value="content.service_area"
                                required
                            />
                            <InputError :message="errors.service_area" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="hours_days">Hari operasional</Label>
                            <Input
                                id="hours_days"
                                name="hours_days"
                                :default-value="content.hours_days"
                                required
                            />
                            <InputError :message="errors.hours_days" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="hours_time">Jam operasional</Label>
                            <Input
                                id="hours_time"
                                name="hours_time"
                                :default-value="content.hours_time"
                                required
                            />
                            <InputError :message="errors.hours_time" />
                        </div>
                    </div>
                </section>

                <section class="rounded-xl border p-5">
                    <h2 class="font-semibold">Teks halaman</h2>
                    <div class="mt-4 grid gap-4">
                        <div class="grid gap-2">
                            <Label for="hero_title">Judul utama</Label>
                            <Input
                                id="hero_title"
                                name="hero_title"
                                maxlength="120"
                                :default-value="content.hero_title"
                                required
                            />
                            <InputError :message="errors.hero_title" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="hero_subtitle">Kalimat pembuka</Label>
                            <textarea
                                id="hero_subtitle"
                                name="hero_subtitle"
                                rows="3"
                                maxlength="400"
                                :class="textareaClass"
                                :value="content.hero_subtitle"
                                required
                            ></textarea>
                            <InputError :message="errors.hero_subtitle" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="about_title"
                                >Judul "Tentang Kami"</Label
                            >
                            <Input
                                id="about_title"
                                name="about_title"
                                maxlength="120"
                                :default-value="content.about_title"
                                required
                            />
                            <InputError :message="errors.about_title" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="about_body">Isi "Tentang Kami"</Label>
                            <textarea
                                id="about_body"
                                name="about_body"
                                rows="5"
                                maxlength="1500"
                                :class="textareaClass"
                                :value="content.about_body"
                                required
                            ></textarea>
                            <InputError :message="errors.about_body" />
                        </div>
                    </div>
                </section>

                <section class="rounded-xl border p-5">
                    <h2 class="font-semibold">Paket dan harga</h2>
                    <p class="text-sm text-muted-foreground">
                        Centang paket yang tampil di bagian "Paket dan harga"
                        halaman depan. Hanya paket aktif dengan harga di atas
                        Rp 0 yang bisa dipilih. Paket baru tampil otomatis.
                    </p>
                    <input
                        type="hidden"
                        name="landing_packages_submitted"
                        value="1"
                    />
                    <div class="mt-3 flex gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="shownPackageIds = packages.map((p) => p.id)"
                        >
                            Pilih semua
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="shownPackageIds = []"
                        >
                            Kosongkan
                        </Button>
                    </div>
                    <ul
                        v-if="packages.length"
                        class="mt-3 grid gap-2 sm:grid-cols-2"
                    >
                        <li v-for="pkg in packages" :key="pkg.id">
                            <label
                                class="flex cursor-pointer items-start gap-3 rounded-lg border p-3 has-[:checked]:border-primary/50 has-[:checked]:bg-muted/40"
                            >
                                <input
                                    v-model="shownPackageIds"
                                    type="checkbox"
                                    name="landing_package_ids[]"
                                    :value="pkg.id"
                                    class="mt-1 size-4"
                                />
                                <span class="grid text-sm">
                                    <span class="font-medium">{{
                                        pkg.name
                                    }}</span>
                                    <span class="text-muted-foreground">
                                        {{ formatRupiah(pkg.price) }}/bulan<template
                                            v-if="pkg.speed_mbps"
                                        >
                                            · {{ pkg.speed_mbps }} Mbps</template
                                        >
                                    </span>
                                    <span
                                        v-if="pkg.sales.length"
                                        class="text-xs text-muted-foreground"
                                    >
                                        Sales: {{ pkg.sales.join(', ') }}
                                    </span>
                                </span>
                            </label>
                        </li>
                    </ul>
                    <p v-else class="mt-3 text-sm text-muted-foreground">
                        Belum ada paket aktif berharga.
                    </p>
                    <InputError :message="errors.landing_package_ids" />
                </section>

                <section class="rounded-xl border p-5">
                    <h2 class="font-semibold">Foto</h2>
                    <p class="text-sm text-muted-foreground">
                        JPG, PNG, atau WEBP, maksimal 4 MB. Foto asli (kantor,
                        teknisi, rumah pelanggan) lebih meyakinkan daripada foto
                        stok.
                    </p>
                    <div class="mt-4 grid gap-5 sm:grid-cols-3">
                        <div
                            v-for="(label, field) in imageFields"
                            :key="field"
                            class="flex flex-col gap-2"
                        >
                            <Label :for="field">{{ label }}</Label>
                            <div
                                class="flex aspect-[4/3] items-center justify-center overflow-hidden rounded-lg border bg-muted/40"
                            >
                                <img
                                    v-if="shownImage(field)"
                                    :src="shownImage(field)!"
                                    :alt="label"
                                    class="size-full object-cover"
                                />
                                <span
                                    v-else
                                    class="px-3 text-center text-xs text-muted-foreground"
                                >
                                    Belum ada foto
                                </span>
                            </div>
                            <input
                                :id="field"
                                :key="`${field}-${fileInputsKey}`"
                                :name="field"
                                type="file"
                                accept="image/jpeg,image/png,image/webp"
                                class="block w-full text-xs file:mr-2 file:rounded-md file:border-0 file:bg-secondary file:px-2.5 file:py-1.5 file:text-xs file:font-medium"
                                @change="onFileChange(field, $event)"
                            />
                            <input
                                v-if="images[field].remove"
                                type="hidden"
                                :name="`remove_${field}`"
                                value="1"
                            />
                            <Button
                                v-if="content[field] && !images[field].preview"
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="w-fit"
                                @click="
                                    images[field].remove = !images[field].remove
                                "
                            >
                                <template v-if="images[field].remove">
                                    <Undo2 class="size-4" />
                                    Batal hapus
                                </template>
                                <template v-else>
                                    <Trash2 class="size-4" />
                                    Hapus foto
                                </template>
                            </Button>
                            <p
                                v-else-if="
                                    !content[field] && !images[field].preview
                                "
                                class="flex items-center gap-1 text-xs text-muted-foreground"
                            >
                                <ImagePlus class="size-3.5" />
                                Tanpa foto, bagian ini tampil tanpa gambar.
                            </p>
                            <InputError :message="errors[field]" />
                        </div>
                    </div>
                </section>
            </fieldset>

            <div v-if="canUpdate" class="flex justify-end">
                <Button type="submit" :disabled="processing">
                    <Spinner v-if="processing" />
                    Simpan
                </Button>
            </div>
        </Form>
    </div>
</template>
