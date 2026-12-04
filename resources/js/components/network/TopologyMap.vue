<script setup lang="ts">
import type { CircleMarker, LayerGroup, Map } from 'leaflet';
import { onBeforeUnmount, onMounted, useTemplateRef, watch } from 'vue';
import { addBaseLayers, DEFAULT_MAP_CENTER, loadLeaflet } from '@/lib/leaflet';
import type { LeafletModule } from '@/lib/leaflet';
import { powerStatusStyle } from '@/lib/powerStatusStyle';
import type { PowerStatus } from '@/lib/splitterChain';

export type TopologyMapNodeType = 'olt' | 'jb' | 'odc' | 'odp' | 'client';

export type TopologyMapNode = {
    key: string;
    type: TopologyMapNodeType;
    label: string;
    sublabel: string;
    badge: string | null;
    powerDb: number | null;
    powerStatus: PowerStatus;
    status: string;
    latitude: number;
    longitude: number;
    /** Nearest ancestor that is also on the map; the cable is drawn to it. */
    parentKey: string | null;
};

const props = defineProps<{
    nodes: TopologyMapNode[];
    typeColors: Record<TopologyMapNodeType, string>;
    highlightKeys: string[];
}>();

const emit = defineEmits<{
    select: [key: string];
}>();

const TYPE_LABELS: Record<TopologyMapNodeType, string> = {
    olt: 'OLT',
    jb: 'JB',
    odc: 'ODC',
    odp: 'ODP',
    client: 'Client',
};

/** Bigger pins higher up the tree, so the backbone stands out. */
const PIN_RADIUS: Record<TopologyMapNodeType, number> = {
    olt: 11,
    jb: 6,
    odc: 9,
    odp: 7,
    client: 6,
};

const mapContainer = useTemplateRef('mapContainer');

let L: LeafletModule | null = null;
let map: Map | null = null;
let edgeLayer: LayerGroup | null = null;
let pinLayer: LayerGroup | null = null;
let resizeObserver: ResizeObserver | null = null;
let isUnmounted = false;
const pins: Record<string, CircleMarker> = {};
// Only re-fit when the set of points changes, so a data refresh after an
// edit doesn't yank the map away from where the user panned.
let lastFittedKey = '';

function escapeHtml(text: string): string {
    return text.replace(
        /[&<>"']/g,
        (char) =>
            ({
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#39;',
            })[char] as string,
    );
}

function tooltipHtml(node: TopologyMapNode): string {
    const color = props.typeColors[node.type];
    const lines = [
        `<div style="display:flex;align-items:center;gap:6px;font-weight:600">
            <span style="display:inline-block;width:8px;height:8px;border-radius:9999px;background:${color}"></span>
            ${escapeHtml(node.label)}
        </div>`,
        `<div style="opacity:.7">${TYPE_LABELS[node.type]} · ${escapeHtml(node.sublabel)}</div>`,
    ];

    if (node.badge) {
        lines.push(`<div>${escapeHtml(node.badge)}</div>`);
    }

    if (node.powerDb !== null) {
        const style = powerStatusStyle[node.powerStatus];
        lines.push(
            `<div style="color:${style.stroke};font-weight:600">${node.powerDb} dBm · ${style.label}</div>`,
        );
    }

    lines.push(
        `<div style="opacity:.7">${node.status === 'active' ? 'Aktif' : 'Nonaktif'}</div>`,
    );

    return lines.join('');
}

function renderLayers(): void {
    if (!L || !map || !edgeLayer || !pinLayer) {
        return;
    }

    const leaflet = L;
    const byKey = Object.fromEntries(props.nodes.map((n) => [n.key, n]));
    const highlighted = new Set(props.highlightKeys);

    edgeLayer.clearLayers();
    pinLayer.clearLayers();

    for (const key of Object.keys(pins)) {
        delete pins[key];
    }

    for (const node of props.nodes) {
        const parent = node.parentKey ? byKey[node.parentKey] : undefined;

        if (!parent) {
            continue;
        }

        const isUnknown = node.powerStatus === 'unknown';

        leaflet
            .polyline(
                [
                    [parent.latitude, parent.longitude],
                    [node.latitude, node.longitude],
                ],
                {
                    color: powerStatusStyle[node.powerStatus].stroke,
                    weight: isUnknown ? 2 : 3,
                    opacity: 0.85,
                    dashArray: isUnknown ? '6,6' : undefined,
                    interactive: false,
                },
            )
            .addTo(edgeLayer);
    }

    for (const node of props.nodes) {
        const isActive = node.status === 'active';
        const isHighlighted = highlighted.has(node.key);
        const ringColor =
            node.powerStatus === 'unknown'
                ? '#ffffff'
                : powerStatusStyle[node.powerStatus].stroke;

        const pin = leaflet
            .circleMarker([node.latitude, node.longitude], {
                radius: PIN_RADIUS[node.type] + (isHighlighted ? 3 : 0),
                fillColor: props.typeColors[node.type],
                fillOpacity: isActive ? 0.95 : 0.45,
                color: isHighlighted ? '#2563eb' : ringColor,
                weight: isHighlighted ? 4 : 2.5,
            })
            .bindTooltip(tooltipHtml(node), {
                direction: 'top',
                offset: [0, -PIN_RADIUS[node.type]],
            })
            .on('click', () => emit('select', node.key))
            .addTo(pinLayer);

        pins[node.key] = pin;
    }

    const fitKey = props.nodes
        .map((n) => `${n.key}:${n.latitude},${n.longitude}`)
        .join('|');

    if (fitKey !== lastFittedKey) {
        lastFittedKey = fitKey;
        fitAll();
    }
}

/** Zoom out so every pin is visible. */
function fitAll(): void {
    if (!L || !map || props.nodes.length === 0) {
        return;
    }

    map.fitBounds(
        L.latLngBounds(props.nodes.map((n) => [n.latitude, n.longitude])),
        { padding: [48, 48], maxZoom: 17 },
    );
}

/** Fly to a pin and show its hover card. Returns false when it isn't on the map. */
function focusNode(key: string): boolean {
    const pin = pins[key];

    if (!map || !pin) {
        return false;
    }

    map.flyTo(pin.getLatLng(), Math.max(map.getZoom(), 17), { duration: 0.6 });
    map.once('moveend', () => pin.openTooltip());

    return true;
}

defineExpose({ fitAll, focusNode });

onMounted(async () => {
    L = await loadLeaflet();

    if (isUnmounted || !mapContainer.value) {
        return;
    }

    map = L.map(mapContainer.value, { zoomControl: false }).setView(
        DEFAULT_MAP_CENTER,
        12,
    );
    L.control.zoom({ position: 'bottomright' }).addTo(map);
    // Top corners hold the topology search box and toolbar.
    addBaseLayers(L, map, 20, 'bottomleft');

    edgeLayer = L.layerGroup().addTo(map);
    pinLayer = L.layerGroup().addTo(map);

    // Fullscreen and window resizes change the container size.
    resizeObserver = new ResizeObserver(() => map?.invalidateSize());
    resizeObserver.observe(mapContainer.value);

    renderLayers();
});

watch(
    () => [props.nodes, props.typeColors, props.highlightKeys],
    renderLayers,
    { deep: true },
);

onBeforeUnmount(() => {
    isUnmounted = true;
    resizeObserver?.disconnect();
    map?.remove();
    map = null;
    edgeLayer = null;
    pinLayer = null;
});
</script>

<template>
    <div ref="mapContainer" class="isolate h-full w-full overflow-hidden" />
</template>
