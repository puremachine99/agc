<script setup lang="ts">
import type { LeafletMouseEvent, Map, Marker } from 'leaflet';
import { onBeforeUnmount, onMounted, useTemplateRef } from 'vue';
import { addBaseLayers, DEFAULT_MAP_CENTER, loadLeaflet } from '@/lib/leaflet';
import type { LeafletModule } from '@/lib/leaflet';

const props = withDefaults(
    defineProps<{
        latitude: number | null;
        longitude: number | null;
        height?: string;
    }>(),
    {
        height: '320px',
    },
);

const emit = defineEmits<{
    pick: [{ latitude: number; longitude: number }];
}>();

const mapContainer = useTemplateRef('mapContainer');

let L: LeafletModule | null = null;
let map: Map | null = null;
let isUnmounted = false;
let marker: Marker | null = null;

function placeMarker(lat: number, lng: number) {
    if (!L || !map) {
        return;
    }

    if (marker) {
        marker.setLatLng([lat, lng]);

        return;
    }

    marker = L.marker([lat, lng], { draggable: true }).addTo(map);
    marker.on('dragend', () => {
        const position = marker?.getLatLng();

        if (position) {
            emit('pick', { latitude: position.lat, longitude: position.lng });
        }
    });
}

onMounted(async () => {
    L = await loadLeaflet();

    if (isUnmounted || !mapContainer.value) {
        return;
    }

    const hasCoordinates = props.latitude !== null && props.longitude !== null;
    const center: [number, number] = hasCoordinates
        ? [props.latitude as number, props.longitude as number]
        : DEFAULT_MAP_CENTER;

    map = L.map(mapContainer.value).setView(center, hasCoordinates ? 17 : 12);

    addBaseLayers(L, map);

    if (hasCoordinates) {
        placeMarker(props.latitude as number, props.longitude as number);
    }

    map.on('click', (event: LeafletMouseEvent) => {
        placeMarker(event.latlng.lat, event.latlng.lng);
        emit('pick', {
            latitude: event.latlng.lat,
            longitude: event.latlng.lng,
        });
    });
});

onBeforeUnmount(() => {
    isUnmounted = true;
    map?.remove();
    map = null;
    marker = null;
});

/**
 * Move the pin and re-center the map on a location set from outside the
 * map itself (e.g. parsed from a pasted share-location link) — kept
 * separate from prop watching so ordinary clicks/drags never trigger an
 * unwanted re-center/re-zoom of the map the user is already looking at.
 */
function setLocation(lat: number, lng: number) {
    if (!map) {
        return;
    }

    placeMarker(lat, lng);
    map.setView([lat, lng], 17);
}

defineExpose({ setLocation });
</script>

<template>
    <div>
        <div
            ref="mapContainer"
            class="isolate w-full overflow-hidden rounded-lg border border-sidebar-border/70 dark:border-sidebar-border"
            :style="{ height }"
        />
        <p class="mt-2 text-xs text-muted-foreground">
            Klik atau geser pin di peta untuk menentukan lokasi.
        </p>
    </div>
</template>
