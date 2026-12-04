<script setup lang="ts">
import { Camera, Images, X } from '@lucide/vue';
import { onBeforeUnmount, ref, useTemplateRef, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';

/**
 * "Foto Rumah" section of a client form: the client's saved photos (each
 * deletable) plus new ones taken with the camera or picked from the gallery.
 * New photos are held in `files` and sent with the form as `fotos[]`.
 */
const files = defineModel<File[]>('files', { required: true });

defineProps<{
    existingPhotos: { id: number; foto_link: string }[];
    deletingPhotoId?: number | null;
    loading?: boolean;
    errors?: Record<string, string>;
}>();

const emit = defineEmits<{
    'delete-existing': [photoId: number];
}>();

/** Mirrors the `fotos` max rule in the client form requests. */
const MAX_NEW_PHOTOS = 10;

const previews = ref<string[]>([]);
const cameraInput = useTemplateRef('cameraInput');
const galleryInput = useTemplateRef('galleryInput');

function revokePreviews() {
    previews.value.forEach((url) => URL.revokeObjectURL(url));
}

// Keep the previews in step when the parent resets the list (new form).
watch(
    files,
    (list) => {
        revokePreviews();
        previews.value = list.map((file) => URL.createObjectURL(file));
    },
    { immediate: true },
);

function addFiles(event: Event) {
    const input = event.target as HTMLInputElement;
    const picked = Array.from(input.files ?? []);

    files.value = [...files.value, ...picked].slice(0, MAX_NEW_PHOTOS);
    input.value = '';
}

function removeNew(index: number) {
    files.value = files.value.filter((_, i) => i !== index);
}

function photoErrors(errors?: Record<string, string>): string[] {
    return Object.entries(errors ?? {})
        .filter(([key]) => key === 'fotos' || key.startsWith('fotos.'))
        .map(([, message]) => message);
}

onBeforeUnmount(revokePreviews);
</script>

<template>
    <section class="space-y-4">
        <div class="flex items-center justify-between gap-2">
            <h3 class="flex items-center gap-2 text-sm font-semibold">
                <Camera class="size-4 text-muted-foreground" />
                Foto Rumah
            </h3>
            <span class="text-xs text-muted-foreground">
                {{ files.length }}/{{ MAX_NEW_PHOTOS }} foto baru · maks. 5
                MB/foto
            </span>
        </div>

        <p
            v-if="loading"
            class="flex items-center gap-2 text-xs text-muted-foreground"
        >
            <Spinner class="size-3" /> Memuat foto tersimpan...
        </p>

        <div
            v-if="existingPhotos.length > 0 || files.length > 0"
            class="grid grid-cols-3 gap-2 sm:grid-cols-4"
        >
            <div
                v-for="photo in existingPhotos"
                :key="photo.id"
                class="relative aspect-square overflow-hidden rounded-md border"
            >
                <a
                    :href="photo.foto_link"
                    target="_blank"
                    rel="noopener noreferrer"
                >
                    <img
                        :src="photo.foto_link"
                        alt="Foto client"
                        class="size-full object-cover"
                    />
                </a>
                <button
                    type="button"
                    class="absolute top-1 right-1 rounded-full bg-black/60 p-1 text-white hover:bg-black/80 disabled:opacity-50"
                    aria-label="Hapus foto"
                    :disabled="deletingPhotoId === photo.id"
                    @click="emit('delete-existing', photo.id)"
                >
                    <Spinner
                        v-if="deletingPhotoId === photo.id"
                        class="size-3"
                    />
                    <X v-else class="size-3" />
                </button>
            </div>
            <div
                v-for="(preview, index) in previews"
                :key="preview"
                class="relative aspect-square overflow-hidden rounded-md border-2 border-primary/60"
            >
                <img
                    :src="preview"
                    alt="Foto baru"
                    class="size-full object-cover"
                />
                <span
                    class="absolute bottom-1 left-1 rounded bg-primary px-1.5 py-0.5 text-[10px] font-medium text-primary-foreground"
                >
                    Baru
                </span>
                <button
                    type="button"
                    class="absolute top-1 right-1 rounded-full bg-black/60 p-1 text-white hover:bg-black/80"
                    aria-label="Batalkan foto"
                    @click="removeNew(index)"
                >
                    <X class="size-3" />
                </button>
            </div>
        </div>

        <div
            class="flex flex-col items-center gap-3 rounded-md border border-dashed px-4 py-5 text-center"
        >
            <p class="text-sm text-muted-foreground">
                Foto bagian depan rumah agar teknisi mudah menemukan lokasi.
            </p>
            <div class="grid w-full grid-cols-2 gap-2 sm:w-auto">
                <Button
                    type="button"
                    variant="outline"
                    :disabled="files.length >= MAX_NEW_PHOTOS"
                    @click="cameraInput?.click()"
                >
                    <Camera class="size-4" />
                    Ambil Foto
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    :disabled="files.length >= MAX_NEW_PHOTOS"
                    @click="galleryInput?.click()"
                >
                    <Images class="size-4" />
                    Dari Galeri
                </Button>
            </div>
        </div>
        <input
            ref="cameraInput"
            type="file"
            accept="image/*"
            capture="environment"
            class="hidden"
            @change="addFiles"
        />
        <input
            ref="galleryInput"
            type="file"
            accept="image/*"
            multiple
            class="hidden"
            @change="addFiles"
        />
        <InputError
            v-for="(message, index) in photoErrors(errors)"
            :key="index"
            :message="message"
        />
    </section>
</template>
