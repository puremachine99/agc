import type * as Leaflet from 'leaflet';
import markerIcon2x from 'leaflet/dist/images/marker-icon-2x.png';
import markerIcon from 'leaflet/dist/images/marker-icon.png';
import markerShadow from 'leaflet/dist/images/marker-shadow.png';
import 'leaflet/dist/leaflet.css';

export type LeafletModule = typeof Leaflet;

type IconDefaultPrototype = {
    _getIconUrl?: unknown;
};

export const DEFAULT_MAP_CENTER: [number, number] = [-6.2088, 106.8456];

let leafletPromise: Promise<LeafletModule> | null = null;

const ESRI_ATTRIBUTION =
    'Citra &copy; Esri, Maxar, Earthstar Geographics, dan komunitas pengguna GIS';

type BaseLayerMode = 'satellite' | 'street';

const BASE_LAYER_STORAGE_KEY = 'map-base-layer';

/** Street map unless the user switched to satellite before. */
function savedBaseLayer(): BaseLayerMode {
    try {
        return localStorage.getItem(BASE_LAYER_STORAGE_KEY) === 'satellite'
            ? 'satellite'
            : 'street';
    } catch {
        return 'street';
    }
}

function saveBaseLayer(mode: BaseLayerMode): void {
    try {
        localStorage.setItem(BASE_LAYER_STORAGE_KEY, mode);
    } catch {
        // Private mode / storage disabled: the toggle still works per map.
    }
}

/**
 * Give a map the street map as background and a single top-right toggle
 * button (top-right unless `position` says otherwise) to switch to satellite imagery (with road/place labels) and back.
 * The last choice is remembered for every map. Imagery is native up to ~z18;
 * deeper zooms upscale instead of going blank.
 */
export function addBaseLayers(
    L: LeafletModule,
    map: Leaflet.Map,
    maxZoom = 20,
    position: Leaflet.ControlPosition = 'topright',
): void {
    const satellite = L.layerGroup([
        L.tileLayer(
            'https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}',
            { attribution: ESRI_ATTRIBUTION, maxNativeZoom: 18, maxZoom },
        ),
        L.tileLayer(
            'https://server.arcgisonline.com/ArcGIS/rest/services/Reference/World_Transportation/MapServer/tile/{z}/{y}/{x}',
            { maxNativeZoom: 18, maxZoom, opacity: 0.9 },
        ),
        L.tileLayer(
            'https://server.arcgisonline.com/ArcGIS/rest/services/Reference/World_Boundaries_and_Places/MapServer/tile/{z}/{y}/{x}',
            { maxNativeZoom: 18, maxZoom },
        ),
    ]);
    const street = L.tileLayer(
        'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',
        {
            attribution: '&copy; OpenStreetMap contributors',
            maxNativeZoom: 19,
            maxZoom,
        },
    );

    let mode = savedBaseLayer();
    map.setMaxZoom(maxZoom);
    (mode === 'satellite' ? satellite : street).addTo(map);

    const ToggleControl = L.Control.extend({
        onAdd() {
            const button = L.DomUtil.create('button', 'leaflet-bar');
            button.type = 'button';
            button.style.cssText =
                'display:flex;align-items:center;gap:6px;height:34px;padding:0 12px;background:#fff;color:#1d302d;font-family:inherit;font-size:12px;font-weight:600;line-height:1;cursor:pointer;border-radius:8px;';

            const render = () => {
                const next = mode === 'satellite' ? 'Peta' : 'Satelit';
                button.textContent = `Tampilkan ${next}`;
                button.title = `Ganti ke tampilan ${next.toLowerCase()}`;
                button.setAttribute(
                    'aria-pressed',
                    String(mode === 'satellite'),
                );
            };

            L.DomEvent.disableClickPropagation(button);
            L.DomEvent.on(button, 'click', (event) => {
                L.DomEvent.preventDefault(event);
                map.removeLayer(mode === 'satellite' ? satellite : street);
                mode = mode === 'satellite' ? 'street' : 'satellite';
                (mode === 'satellite' ? satellite : street).addTo(map);
                saveBaseLayer(mode);
                render();
            });

            render();

            return button;
        },
    });

    new ToggleControl({ position }).addTo(map);
}

/**
 * Leaflet touches `window` as soon as it is imported, which crashes SSR
 * (Node has no window). Load it lazily — call this only from onMounted /
 * other browser-only code — and reuse the same instance afterwards.
 */
export function loadLeaflet(): Promise<LeafletModule> {
    leafletPromise ??= import('leaflet').then((module) => {
        const L = (module.default ?? module) as LeafletModule;

        delete (L.Icon.Default.prototype as IconDefaultPrototype)._getIconUrl;

        L.Icon.Default.mergeOptions({
            iconRetinaUrl: markerIcon2x,
            iconUrl: markerIcon,
            shadowUrl: markerShadow,
        });

        return L;
    });

    return leafletPromise;
}
