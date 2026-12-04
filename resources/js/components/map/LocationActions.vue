<script setup lang="ts">
import { Check, Copy, ExternalLink } from '@lucide/vue';
import { computed, onBeforeUnmount, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { copyToClipboard } from '@/lib/clipboard';
import { formatCoordinates, googleMapsLink } from '@/lib/location-link';

/**
 * Read-only location toolbar shown under a map: displays the coordinates
 * and offers "open in Google Maps", "copy coordinates" and "copy link".
 */
const props = defineProps<{
    latitude: number;
    longitude: number;
}>();

const coordinates = computed(() =>
    formatCoordinates(props.latitude, props.longitude),
);
const mapsLink = computed(() =>
    googleMapsLink(props.latitude, props.longitude),
);

const copied = ref<'coordinates' | 'link' | null>(null);
let copiedTimer: ReturnType<typeof setTimeout> | undefined;

async function copy(kind: 'coordinates' | 'link') {
    const text = kind === 'coordinates' ? coordinates.value : mapsLink.value;

    if (await copyToClipboard(text)) {
        copied.value = kind;
        clearTimeout(copiedTimer);
        copiedTimer = setTimeout(() => (copied.value = null), 1500);
    }
}

onBeforeUnmount(() => clearTimeout(copiedTimer));
</script>

<template>
    <div
        class="flex flex-wrap items-center gap-x-3 gap-y-2 rounded-md border bg-muted/40 px-3 py-2 text-xs"
    >
        <span class="text-muted-foreground">Lat, Long:</span>
        <code class="font-mono font-medium tabular-nums">{{
            coordinates
        }}</code>
        <span class="ml-auto flex flex-wrap items-center gap-1">
            <Button
                type="button"
                variant="ghost"
                size="sm"
                class="h-7 px-2 text-xs"
                @click="copy('coordinates')"
            >
                <Check v-if="copied === 'coordinates'" class="size-3.5" />
                <Copy v-else class="size-3.5" />
                {{ copied === 'coordinates' ? 'Tersalin' : 'Salin koordinat' }}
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
                {{ copied === 'link' ? 'Tersalin' : 'Salin URL' }}
            </Button>
            <Button
                as-child
                variant="outline"
                size="sm"
                class="h-7 px-2 text-xs"
            >
                <a :href="mapsLink" target="_blank" rel="noopener noreferrer">
                    <ExternalLink class="size-3.5" />
                    Buka di Google Maps
                </a>
            </Button>
        </span>
    </div>
</template>
