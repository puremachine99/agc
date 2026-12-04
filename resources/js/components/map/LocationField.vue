<script setup lang="ts">
import { Check, Copy, ExternalLink, MapPin } from '@lucide/vue';
import { onBeforeUnmount, ref, useTemplateRef, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import MapPicker from '@/components/map/MapPicker.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { copyToClipboard } from '@/lib/clipboard';
import {
    formatCoordinates,
    googleMapsLink,
    parseLocationLink,
} from '@/lib/location-link';

/**
 * "Titik Lokasi" field, synced both ways:
 * - paste a share-location / Google Maps link → the pin jumps there;
 * - click or drag the pin → the field gets a Google Maps link for it.
 * The coordinates are shown below with copy buttons and posted as hidden
 * `latitude` / `longitude` inputs.
 */
const latitude = defineModel<number | null>('latitude', { default: null });
const longitude = defineModel<number | null>('longitude', { default: null });

withDefaults(
    defineProps<{
        /** Names of the hidden inputs posted with the form. */
        latitudeName?: string;
        longitudeName?: string;
        errors?: { latitude?: string; longitude?: string };
    }>(),
    { latitudeName: 'latitude', longitudeName: 'longitude' },
);

const mapPicker = useTemplateRef('mapPicker');

function currentLink(): string {
    return latitude.value !== null && longitude.value !== null
        ? googleMapsLink(latitude.value, longitude.value)
        : '';
}

const linkText = ref(currentLink());
const linkError = ref<string | null>(null);
const copied = ref<'coordinates' | 'link' | null>(null);

/** Link we wrote ourselves; typing/pasting anything else gets parsed. */
let generatedLink = linkText.value;
let parseTimer: ReturnType<typeof setTimeout> | undefined;
let copiedTimer: ReturnType<typeof setTimeout> | undefined;

/** Last point written from inside this field (vs. changed by the parent). */
let lastSetPoint: [number | null, number | null] = [
    latitude.value,
    longitude.value,
];

function setPoint(lat: number, lng: number) {
    lastSetPoint = [lat, lng];
    latitude.value = lat;
    longitude.value = lng;
}

/** Map click/drag: store the point and show its Google Maps link. */
function onPick(point: { latitude: number; longitude: number }) {
    setPoint(point.latitude, point.longitude);
    generatedLink = googleMapsLink(point.latitude, point.longitude);
    linkText.value = generatedLink;
    linkError.value = null;
}

/** Parse the field; `quiet` skips the error while the user is still typing. */
function applyLink(quiet = false) {
    clearTimeout(parseTimer);

    if (linkText.value.trim() === '' || linkText.value === generatedLink) {
        linkError.value = null;

        return;
    }

    const parsed = parseLocationLink(linkText.value);

    if (!parsed) {
        if (!quiet) {
            linkError.value =
                'Link tidak dikenali. Pakai link "Bagikan Lokasi" lengkap dari WhatsApp/Google Maps (bukan link singkat seperti goo.gl / maps.app.goo.gl).';
        }

        return;
    }

    linkError.value = null;
    setPoint(parsed.latitude, parsed.longitude);
    mapPicker.value?.setLocation(parsed.latitude, parsed.longitude);
}

/** Auto-apply shortly after typing/pasting, without needing "Terapkan". */
watch(linkText, (value) => {
    if (value === generatedLink) {
        return;
    }

    clearTimeout(parseTimer);
    parseTimer = setTimeout(() => applyLink(true), 400);
});

/** Coordinates replaced by the parent (e.g. form reset): follow them. */
watch([latitude, longitude], ([lat, lng]) => {
    if (lat === lastSetPoint[0] && lng === lastSetPoint[1]) {
        return;
    }

    lastSetPoint = [lat, lng];
    generatedLink =
        lat !== null && lng !== null ? googleMapsLink(lat, lng) : '';
    linkText.value = generatedLink;
    linkError.value = null;

    if (lat !== null && lng !== null) {
        mapPicker.value?.setLocation(lat, lng);
    }
});

async function copy(kind: 'coordinates' | 'link') {
    if (latitude.value === null || longitude.value === null) {
        return;
    }

    const text =
        kind === 'coordinates'
            ? formatCoordinates(latitude.value, longitude.value)
            : googleMapsLink(latitude.value, longitude.value);

    if (await copyToClipboard(text)) {
        copied.value = kind;
        clearTimeout(copiedTimer);
        copiedTimer = setTimeout(() => (copied.value = null), 1500);
    }
}

onBeforeUnmount(() => {
    clearTimeout(parseTimer);
    clearTimeout(copiedTimer);
});
</script>

<template>
    <div class="grid gap-2">
        <Label for="location_link">Titik Lokasi</Label>
        <div class="flex flex-col gap-2 sm:flex-row">
            <Input
                id="location_link"
                v-model="linkText"
                inputmode="url"
                autocomplete="off"
                placeholder="Tempel link share lokasi WhatsApp/Google Maps…"
                :aria-invalid="linkError ? true : undefined"
                aria-describedby="location_link_help"
                @keydown.enter.prevent="applyLink()"
                @blur="applyLink()"
            />
            <Button
                type="button"
                variant="outline"
                class="shrink-0"
                @click="applyLink()"
            >
                <MapPin class="size-4" />
                Terapkan
            </Button>
        </div>

        <p v-if="linkError" class="text-xs text-destructive" role="alert">
            {{ linkError }}
        </p>

        <div
            v-if="latitude !== null && longitude !== null"
            id="location_link_help"
            class="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-md border bg-muted/40 px-3 py-2 text-xs"
        >
            <span class="text-muted-foreground">Lat, Long:</span>
            <code class="font-mono font-medium tabular-nums">{{
                formatCoordinates(latitude, longitude)
            }}</code>
            <span class="ml-auto flex items-center gap-1">
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    class="h-7 px-2 text-xs"
                    @click="copy('coordinates')"
                >
                    <Check v-if="copied === 'coordinates'" class="size-3.5" />
                    <Copy v-else class="size-3.5" />
                    {{
                        copied === 'coordinates'
                            ? 'Tersalin'
                            : 'Salin koordinat'
                    }}
                </Button>
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    class="h-7 px-2 text-xs"
                    @click="copy('link')"
                >
                    <Check v-if="copied === 'link'" class="size-3.5" />
                    <Copy v-else class="size-3.5" />
                    {{ copied === 'link' ? 'Tersalin' : 'Salin link' }}
                </Button>
            </span>
        </div>
        <Button
            v-if="latitude !== null && longitude !== null"
            as-child
            variant="outline"
            size="sm"
            class="w-fit"
        >
            <a
                :href="googleMapsLink(latitude, longitude)"
                target="_blank"
                rel="noopener noreferrer"
            >
                <ExternalLink class="size-4" />
                Buka di Google Maps
            </a>
        </Button>
        <p v-else id="location_link_help" class="text-xs text-muted-foreground">
            Belum ada titik lokasi.
        </p>

        <MapPicker
            ref="mapPicker"
            :latitude="latitude"
            :longitude="longitude"
            @pick="onPick"
        />

        <input type="hidden" :name="latitudeName" :value="latitude ?? ''" />
        <input type="hidden" :name="longitudeName" :value="longitude ?? ''" />
        <InputError :message="errors?.latitude" />
        <InputError :message="errors?.longitude" />
    </div>
</template>
