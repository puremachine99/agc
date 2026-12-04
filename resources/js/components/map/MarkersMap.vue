<script setup lang="ts">
import type { LayerGroup, Map } from 'leaflet';
import { onBeforeUnmount, onMounted, useTemplateRef, watch } from 'vue';
import { addBaseLayers, DEFAULT_MAP_CENTER, loadLeaflet } from '@/lib/leaflet';
import type { LeafletModule } from '@/lib/leaflet';

export type MapMarker = {
    id: number | string;
    latitude: number;
    longitude: number;
    title: string;
    description?: string;
};

const props = withDefaults(
    defineProps<{
        markers: MapMarker[];
        height?: string;
    }>(),
    {
        height: '420px',
    },
);

const mapContainer = useTemplateRef('mapContainer');

let L: LeafletModule | null = null;
let map: Map | null = null;
let isUnmounted = false;
let layerGroup: LayerGroup | null = null;
// Only re-fit the view when the markers actually move, so a background
// data refresh doesn't yank the map away from where the user panned.
let lastFittedKey = '';

function renderMarkers() {
    if (!L || !map || !layerGroup) {
        return;
    }

    const leaflet = L;

    layerGroup.clearLayers();

    props.markers.forEach((item) => {
        leaflet
            .marker([item.latitude, item.longitude])
            .bindPopup(
                `<strong>${item.title}</strong>${item.description ? `<br>${item.description}` : ''}`,
            )
            .addTo(layerGroup as LayerGroup);
    });

    const fitKey = props.markers
        .map((item) => `${item.id}:${item.latitude},${item.longitude}`)
        .join('|');

    if (props.markers.length > 0 && fitKey !== lastFittedKey) {
        lastFittedKey = fitKey;
        const bounds = leaflet.latLngBounds(
            props.markers.map((item) => [item.latitude, item.longitude]),
        );
        map.fitBounds(bounds, { padding: [32, 32], maxZoom: 16 });
    }
}

onMounted(async () => {
    L = await loadLeaflet();

    if (isUnmounted || !mapContainer.value) {
        return;
    }

    map = L.map(mapContainer.value).setView(DEFAULT_MAP_CENTER, 12);

    addBaseLayers(L, map);

    layerGroup = L.layerGroup().addTo(map);

    renderMarkers();
});

watch(() => props.markers, renderMarkers, { deep: true });

onBeforeUnmount(() => {
    isUnmounted = true;
    map?.remove();
    map = null;
    layerGroup = null;
});
</script>

<template>
    <div
        ref="mapContainer"
        class="isolate w-full overflow-hidden rounded-lg border border-sidebar-border/70 dark:border-sidebar-border"
        :style="{ height }"
    />
</template>
