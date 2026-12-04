<script setup lang="ts">
import { useForm, usePage } from '@inertiajs/vue3';
import { Bug, Camera, ImagePlus, X } from '@lucide/vue';
import { computed, onBeforeUnmount, ref } from 'vue';
import { toast } from 'vue-sonner';
import BugReportController from '@/actions/App/Http/Controllers/BugReportController';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useEdgeSnapDrag } from '@/composables/useEdgeSnapDrag';
import { collectDebugContext } from '@/lib/debugCapture';
import { suppressErrorToast } from '@/lib/flashToast';

/**
 * The floating "Laporkan Error" bubble on every staff page; it can be
 * dragged anywhere and sticks to the nearer left/right edge. The user only gives a screenshot and a note; the page, the
 * account, the time and the browser's recent errors are sent along.
 */

const page = usePage();
const isOpen = ref(false);
const isCapturing = ref(false);

const form = useForm<{
    screenshot: File | null;
    note: string;
    url: string;
    page_component: string;
    client_context: string;
}>({
    screenshot: null,
    note: '',
    url: '',
    page_component: '',
    client_context: '',
});

/** What is captured automatically, shown so the user knows it is sent. */
const currentPath = ref('');
const userName = computed(() => page.props.auth?.user?.name ?? '-');

function open() {
    currentPath.value = window.location.pathname + window.location.search;
    isOpen.value = true;
}

const bubble = useEdgeSnapDrag({
    storageKey: 'bug-report-bubble-position',
    size: 48,
});
const openFromBubble = bubble.guardClick(open);

/** Bumped to remount (and so clear) the file input. */
const screenshotInputKey = ref(0);
const screenshotPreview = ref<string | null>(null);

function setScreenshot(file: File | null) {
    form.screenshot = file;
    form.clearErrors('screenshot');

    if (screenshotPreview.value) {
        URL.revokeObjectURL(screenshotPreview.value);
    }

    screenshotPreview.value = file ? URL.createObjectURL(file) : null;
}

function onScreenshotChange(event: Event) {
    setScreenshot((event.target as HTMLInputElement).files?.[0] ?? null);
}

function clearScreenshot() {
    setScreenshot(null);
    screenshotInputKey.value++;
}

/** A screenshot copied to the clipboard can be pasted straight in (Ctrl+V). */
function onPaste(event: ClipboardEvent) {
    const image = Array.from(event.clipboardData?.files ?? []).find((file) =>
        file.type.startsWith('image/'),
    );

    if (image) {
        event.preventDefault();
        setScreenshot(image);
    }
}

/**
 * Screen capture through the browser's own "share this tab" prompt — only
 * desktop browsers have it; on phones the user uploads a screenshot.
 */
const canCaptureScreen =
    typeof navigator !== 'undefined' &&
    typeof navigator.mediaDevices?.getDisplayMedia === 'function';

function wait(ms: number): Promise<void> {
    return new Promise((resolve) => setTimeout(resolve, ms));
}

async function captureScreen() {
    isCapturing.value = true;
    // Hide the dialog so the screenshot shows the page itself.
    isOpen.value = false;
    await wait(300);

    let stream: MediaStream | null = null;

    try {
        stream = await navigator.mediaDevices.getDisplayMedia({
            video: { displaySurface: 'browser' },
            audio: false,
            // Chrome/Edge: offer this tab first in the picker.
            preferCurrentTab: true,
            selfBrowserSurface: 'include',
        } as DisplayMediaStreamOptions);

        const video = document.createElement('video');
        video.srcObject = stream;
        video.muted = true;
        await video.play();
        // Let the browser's share prompt disappear from the frame.
        await wait(400);

        const canvas = document.createElement('canvas');
        canvas.width = video.videoWidth;
        canvas.height = video.videoHeight;
        canvas.getContext('2d')?.drawImage(video, 0, 0);

        const blob = await new Promise<Blob | null>((resolve) =>
            canvas.toBlob(resolve, 'image/png'),
        );

        if (blob) {
            setScreenshot(
                new File([blob], `screenshot-${Date.now()}.png`, {
                    type: 'image/png',
                }),
            );
        }
    } catch (error) {
        // NotAllowedError: the user cancelled the share prompt.
        if (!(
            error instanceof DOMException && error.name === 'NotAllowedError'
        )) {
            toast.error(
                'Gagal mengambil screenshot. Silakan upload gambar secara manual.',
            );
        }
    } finally {
        stream?.getTracks().forEach((track) => track.stop());
        isCapturing.value = false;
        isOpen.value = true;
    }
}

function submit() {
    if (!form.screenshot) {
        form.setError('screenshot', 'Screenshot wajib dilampirkan.');

        return;
    }

    // Errors show next to the fields; no extra toast behind the dialog.
    suppressErrorToast(true);

    form.transform((data) => ({
        ...data,
        url: window.location.href,
        page_component: page.component,
        client_context: JSON.stringify(collectDebugContext()),
    })).post(BugReportController.store.url(), {
        forceFormData: true,
        preserveScroll: true,
        preserveState: true,
        onFinish: () => suppressErrorToast(false),
        onSuccess: () => {
            isOpen.value = false;
            form.reset();
            clearScreenshot();
        },
    });
}

onBeforeUnmount(() => {
    if (screenshotPreview.value) {
        URL.revokeObjectURL(screenshotPreview.value);
    }
});
</script>

<template>
    <div class="print:hidden">
        <button
            v-show="!isOpen && !isCapturing"
            type="button"
            :style="bubble.style.value"
            class="z-40 flex cursor-grab items-center justify-center rounded-full bg-destructive text-white shadow-lg ring-4 ring-background select-none hover:brightness-110 focus-visible:ring-ring focus-visible:outline-none active:cursor-grabbing"
            :class="{ 'scale-110 shadow-2xl': bubble.isDragging.value }"
            aria-label="Laporkan error (bisa digeser)"
            title="Laporkan error — geser untuk memindahkan"
            data-test="bug-report-bubble"
            v-on="bubble.listeners"
            @click="openFromBubble"
        >
            <Bug class="pointer-events-none size-5" />
        </button>

        <Dialog v-model:open="isOpen">
            <DialogContent class="sm:max-w-lg" @paste="onPaste">
                <form class="grid gap-4" @submit.prevent="submit">
                    <DialogHeader>
                        <DialogTitle>Laporkan Error</DialogTitle>
                        <DialogDescription>
                            Lampirkan screenshot dan ceritakan apa yang salah.
                        </DialogDescription>
                    </DialogHeader>

                    <div class="grid gap-2">
                        <Label for="bug-screenshot">Screenshot</Label>
                        <div v-if="screenshotPreview" class="relative w-fit">
                            <img
                                :src="screenshotPreview"
                                alt="Pratinjau screenshot"
                                class="max-h-56 w-fit rounded-md border object-contain"
                            />
                            <Button
                                type="button"
                                variant="secondary"
                                size="icon"
                                class="absolute top-1 right-1 size-7"
                                aria-label="Hapus screenshot"
                                @click="clearScreenshot"
                            >
                                <X class="size-4" />
                            </Button>
                        </div>
                        <template v-else>
                            <Button
                                v-if="canCaptureScreen"
                                type="button"
                                variant="outline"
                                :disabled="isCapturing"
                                @click="captureScreen"
                            >
                                <Camera class="size-4" />
                                Ambil screenshot halaman ini
                            </Button>
                            <label
                                for="bug-screenshot"
                                class="flex cursor-pointer flex-col items-center gap-1 rounded-md border border-dashed px-4 py-5 text-center text-sm text-muted-foreground hover:bg-muted/50"
                            >
                                <ImagePlus class="size-6" />
                                <span>
                                    Upload gambar<span class="hidden md:inline"
                                        >, atau tempel (Ctrl+V)</span
                                    >
                                </span>
                            </label>
                        </template>
                        <input
                            id="bug-screenshot"
                            :key="screenshotInputKey"
                            type="file"
                            accept="image/*"
                            class="sr-only"
                            @change="onScreenshotChange"
                        />
                        <InputError :message="form.errors.screenshot" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="bug-note">Catatan</Label>
                        <textarea
                            id="bug-note"
                            v-model="form.note"
                            rows="4"
                            required
                            maxlength="2000"
                            placeholder="Mis. waktu klik Simpan di halaman invoice muncul error dan datanya tidak tersimpan"
                            class="flex w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm"
                        ></textarea>
                        <InputError :message="form.errors.note" />
                    </div>

                    <div
                        class="rounded-md bg-muted/60 px-3 py-2 text-xs text-muted-foreground"
                    >
                        Ikut terkirim otomatis: halaman
                        <span class="font-mono break-all">{{
                            currentPath
                        }}</span>
                        , akun <span class="font-medium">{{ userName }}</span
                        >, waktu, info perangkat & error teknis terakhir.
                    </div>

                    <DialogFooter>
                        <DialogClose as-child>
                            <Button type="button" variant="secondary">
                                Batal
                            </Button>
                        </DialogClose>
                        <Button type="submit" :disabled="form.processing">
                            <Spinner v-if="form.processing" />
                            Kirim Laporan
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
