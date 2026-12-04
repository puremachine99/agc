<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ExternalLink,
    ImageIcon,
    MapPin,
    LayoutGrid,
    Map as MapIcon,
    Maximize,
    Network,
    Minimize,
    Pencil,
    Plus,
    Scan,
    Search,
    Trash2,
    Undo2,
    ZoomIn,
    ZoomOut,
} from '@lucide/vue';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    reactive,
    ref,
    useTemplateRef,
    watch,
} from 'vue';
import { toast } from 'vue-sonner';
import JointBoxController from '@/actions/App/Http/Controllers/Network/JointBoxController';
import NodePhotoController from '@/actions/App/Http/Controllers/Network/NodePhotoController';
import OdcController from '@/actions/App/Http/Controllers/Network/OdcController';
import OdpController from '@/actions/App/Http/Controllers/Network/OdpController';
import OdpPortController from '@/actions/App/Http/Controllers/Network/OdpPortController';
import OltController from '@/actions/App/Http/Controllers/Network/OltController';
import PowerMeasurementController from '@/actions/App/Http/Controllers/Network/PowerMeasurementController';
import TopologyColorController from '@/actions/App/Http/Controllers/Network/TopologyColorController';
import TopologyPositionController from '@/actions/App/Http/Controllers/Network/TopologyPositionController';
import LocationActions from '@/components/map/LocationActions.vue';
import LocationField from '@/components/map/LocationField.vue';
import MarkersMap from '@/components/map/MarkersMap.vue';
import ClientSimulationDialog from '@/components/network/ClientSimulationDialog.vue';
import JointBoxFormDialog from '@/components/network/JointBoxFormDialog.vue';
import type {
    JointBoxConfig,
    JointBoxEntry,
} from '@/components/network/JointBoxFormDialog.vue';
import MeasurementFormDialog from '@/components/network/MeasurementFormDialog.vue';
import MeasurementPanel from '@/components/network/MeasurementPanel.vue';
import OltPonPortsField, {
    ponRowsFrom,
} from '@/components/network/OltPonPortsField.vue';
import type {
    OltPonPortEntry,
    PonPortRow,
} from '@/components/network/OltPonPortsField.vue';
import SplitterChainView from '@/components/network/SplitterChainView.vue';
import TopologyMap from '@/components/network/TopologyMap.vue';
import type { TopologyMapNode } from '@/components/network/TopologyMap.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Sheet,
    SheetContent,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';
import { confirmAction } from '@/composables/useConfirm';
import { usePermissions } from '@/composables/usePermissions';
import { powerStatusStyle, powerWarningText } from '@/lib/powerStatusStyle';
import {
    availablePresets,
    boxInputDb,
    boxJointLossDb,
    cableLossDb,
    clientOutputsOf,
    computeChain,
    isProblemStatus,
    matchingPreset,
    nextSplitterKey,
    outputLabel,
    outputNames,
    portFinalPowerDb,
    portPowerBreakdown,
    powerAt,
    powerStatus,
} from '@/lib/splitterChain';
import type {
    PowerStatus,
    Splitter,
    SplitterPreset,
    SplitterLossConfig,
    SplitterOutputRole,
    SplitterPower,
} from '@/lib/splitterChain';
import { index as clientsIndex } from '@/routes/clients';
import { topology as index } from '@/routes/network';
import type { PowerMeasurement } from '@/types';

type ClientLeaf = {
    id: number;
    name: string;
    status: 'active' | 'inactive' | 'suspended';
    package: { id: number; name: string } | null;
    router_ip: string | null;
    modem_sn: string | null;
    latitude: number | null;
    longitude: number | null;
    diagram_x: number | null;
    diagram_y: number | null;
};

type OdpPortEntry = {
    id: number;
    odp_id: number;
    port_number: number;
    client_id: number | null;
    label: string | null;
    client_address: string | null;
    latitude: number | null;
    longitude: number | null;
    foto_link: string | null;
    cable_brought_m: number | null;
    cable_remaining_m: number | null;
    cable_used_m: number | null;
    splice_notes: string | null;
    cable_loss_db: number | null;
    final_power_db: number | null;
    measurements: PowerMeasurement[];
};

type OdpNode = {
    id: number;
    odc_id: number;
    parent_odp_id: number | null;
    code: string;
    name: string;
    latitude: number;
    longitude: number;
    address: string | null;
    /** Photo of where the box hangs, so it can be found in the field. */
    foto_link: string | null;
    notes: string | null;
    capacity_ports: number;
    splitter_ratio: string | null;
    splitter_plc: string | null;
    splitters: Splitter[] | null;
    splitter_powers: SplitterPower[] | null;
    feed_output: string | null;
    feeder_cable_m: number | null;
    connector_count: number | null;
    splice_count: number | null;
    input_db: number | null;
    output_db: number | null;
    next_db: number | null;
    status: string;
    diagram_x: number | null;
    diagram_y: number | null;
    updated_by: { id: number; name: string } | null;
    updated_at: string;
    clients: ClientLeaf[];
    ports: OdpPortEntry[];
    measurements: PowerMeasurement[];
};

type OdcNode = {
    id: number;
    olt_id: number;
    parent_odc_id: number | null;
    code: string;
    name: string;
    latitude: number;
    longitude: number;
    address: string | null;
    /** Photo of where the box hangs, so it can be found in the field. */
    foto_link: string | null;
    notes: string | null;
    pon_port: number | null;
    capacity_ports: number;
    splitter_ratio: string | null;
    splitter_plc: string | null;
    splitters: Splitter[] | null;
    splitter_powers: SplitterPower[] | null;
    feed_output: string | null;
    feeder_cable_m: number | null;
    connector_count: number | null;
    splice_count: number | null;
    input_db: number | null;
    output_db: number | null;
    next_db: number | null;
    status: string;
    diagram_x: number | null;
    diagram_y: number | null;
    updated_by: { id: number; name: string } | null;
    updated_at: string;
    joint_box: JointBoxEntry | null;
    odps: OdpNode[];
    measurements: PowerMeasurement[];
};

type OltNode = {
    id: number;
    code: string;
    name: string;
    latitude: number;
    longitude: number;
    address: string | null;
    notes: string | null;
    status: string;
    diagram_x: number | null;
    diagram_y: number | null;
    updated_by: { id: number; name: string } | null;
    updated_at: string;
    pon_ports: OltPonPortEntry[];
    odcs: OdcNode[];
};

const props = defineProps<{
    olts: OltNode[];
    ponConfig: SplitterLossConfig;
    typeColors: Record<NodeType, string>;
    jointBoxConfig: JointBoxConfig;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Topologi', href: index() }],
    },
});

type NodeType = 'olt' | 'jb' | 'odc' | 'odp' | 'client';

type DiagramNode = {
    key: string;
    type: NodeType;
    id: number;
    code: string;
    label: string;
    sublabel: string;
    badge: string | null;
    powerDb: number | null;
    powerStatus: PowerStatus;
    status: string;
    x: number;
    y: number;
    children: DiagramNode[];
    detail: OltNode | JointBoxEntry | OdcNode | OdpNode | ClientLeaf;
};

const H_SPACING = 180;
const V_SPACING = 130;
const MARGIN = 60;
const GRID_SIZE = 20;
const MIN_ZOOM = 0.25;
const MAX_ZOOM = 2;
const ZOOM_STEP = 0.1;

function clamp(value: number, min: number, max: number): number {
    return Math.min(max, Math.max(min, value));
}

function snapToGrid(value: number): number {
    return Math.round(value / GRID_SIZE) * GRID_SIZE;
}

function assignPositions(
    nodes: DiagramNode[],
    depth: number,
    leafCounter: { value: number },
): void {
    for (const node of nodes) {
        if (node.children.length === 0) {
            node.x = leafCounter.value;
            leafCounter.value += 1;
        } else {
            assignPositions(node.children, depth + 1, leafCounter);
            const xs = node.children.map((c) => c.x);
            node.x = (Math.min(...xs) + Math.max(...xs)) / 2;
        }

        node.y = depth;
    }
}

function buildClientNode(client: ClientLeaf, odp: OdpNode): DiagramNode {
    const powerDb =
        odp.ports.find((port) => port.client_id === client.id)
            ?.final_power_db ?? null;

    return {
        key: `client-${client.id}`,
        type: 'client',
        id: client.id,
        code: '',
        label: client.name,
        sublabel: client.package?.name ?? 'Belum ada paket',
        badge: client.router_ip,
        powerDb,
        powerStatus: powerStatus(powerDb, props.ponConfig),
        status: client.status,
        x: 0,
        y: 0,
        children: [],
        detail: client,
    };
}

function buildOdpNode(odp: OdpNode, allOdps: OdpNode[]): DiagramNode {
    const children = [
        ...allOdps
            .filter((child) => child.parent_odp_id === odp.id)
            .map((child) => buildOdpNode(child, allOdps)),
        ...odp.clients.map((client) => buildClientNode(client, odp)),
    ];

    return {
        key: `odp-${odp.id}`,
        type: 'odp',
        id: odp.id,
        code: odp.code,
        label: odp.name,
        sublabel: odp.code,
        badge:
            odp.output_db !== null
                ? null
                : `${odp.clients.length}/${odp.capacity_ports} port`,
        powerDb: odp.output_db,
        powerStatus: powerStatus(odp.output_db, props.ponConfig),
        status: odp.status,
        x: 0,
        y: 0,
        children,
        detail: odp,
    };
}

/**
 * An ODC's JB sits on the cable feeding it, so it goes between the ODC and
 * the node above it. Without a JB the ODC is returned as is.
 */
function withJointBox(odc: OdcNode, odcNode: DiagramNode): DiagramNode {
    const jb = odc.joint_box;

    if (!jb) {
        return odcNode;
    }

    return {
        key: `jb-${jb.id}`,
        type: 'jb',
        id: jb.id,
        code: jb.code,
        label: jb.name,
        sublabel: `${jb.code} · ${jb.core_count} core`,
        badge: null,
        powerDb: null,
        // The cable is as healthy as the ODC it feeds, so the line above the
        // JB keeps the color it had before the JB was added.
        powerStatus: odcNode.powerStatus,
        status: odcNode.status,
        x: 0,
        y: 0,
        children: [odcNode],
        detail: jb,
    };
}

function buildOdcNode(odc: OdcNode, allOdcs: OdcNode[]): DiagramNode {
    const childOdcNodes = allOdcs
        .filter((child) => child.parent_odc_id === odc.id)
        .map((child) => withJointBox(child, buildOdcNode(child, allOdcs)));

    const childOdpNodes = odc.odps
        .filter((odp) => odp.parent_odp_id === null)
        .map((odp) => buildOdpNode(odp, odc.odps));

    return {
        key: `odc-${odc.id}`,
        type: 'odc',
        id: odc.id,
        code: odc.code,
        label: odc.name,
        sublabel: odc.pon_port ? `${odc.code} · Pon ${odc.pon_port}` : odc.code,
        badge:
            odc.output_db !== null
                ? null
                : `${odc.odps.filter((o) => o.parent_odp_id === null).length}/${odc.capacity_ports} ODP`,
        powerDb: odc.output_db,
        // ODC outputs are naturally strong, so only check for weak signal.
        powerStatus: powerStatus(odc.output_db, props.ponConfig, false),
        status: odc.status,
        x: 0,
        y: 0,
        detail: odc,
        children: [...childOdcNodes, ...childOdpNodes],
    };
}

const tree = computed<DiagramNode[]>(() => {
    const roots: DiagramNode[] = props.olts.map((olt) => ({
        key: `olt-${olt.id}`,
        type: 'olt',
        id: olt.id,
        code: olt.code,
        label: olt.name,
        sublabel: olt.code,
        badge: olt.pon_ports.length
            ? `${olt.pon_ports.length} PON · ${olt.odcs.length} ODC`
            : `${olt.odcs.length} ODC`,
        powerDb: null,
        powerStatus: 'unknown',
        status: olt.status,
        x: 0,
        y: 0,
        detail: olt,
        children: olt.odcs
            .filter((odc) => odc.parent_odc_id === null)
            .map((odc) => withJointBox(odc, buildOdcNode(odc, olt.odcs))),
    }));

    const leafCounter = { value: 0 };
    assignPositions(roots, 0, leafCounter);

    return roots;
});

/** Children of a node, looking through the JBs sitting on the cables below it. */
function realChildren(node: DiagramNode | undefined): DiagramNode[] {
    return (node?.children ?? []).flatMap((child) =>
        child.type === 'jb' ? child.children : [child],
    );
}

function flatten(nodes: DiagramNode[]): DiagramNode[] {
    return nodes.flatMap((node) => [node, ...flatten(node.children)]);
}

const allNodes = computed(() => flatten(tree.value));

const edges = computed(() => {
    const list: { from: DiagramNode; to: DiagramNode }[] = [];

    function walk(nodes: DiagramNode[]) {
        for (const node of nodes) {
            for (const child of node.children) {
                list.push({ from: node, to: child });
            }

            walk(node.children);
        }
    }

    walk(tree.value);

    return list;
});

function autoLayoutPixel(node: DiagramNode, axis: 'x' | 'y'): number {
    return axis === 'x'
        ? MARGIN + node.x * H_SPACING
        : MARGIN + node.y * V_SPACING;
}

const positions = reactive<Record<string, { x: number; y: number }>>({});
// Declared before the immediate `props.olts` watcher below calls
// centerCanvas(), which reads it synchronously.
const hasCentered = ref(false);

function initPositions() {
    for (const node of allNodes.value) {
        const saved =
            node.detail.diagram_x != null && node.detail.diagram_y != null;

        positions[node.key] = saved
            ? {
                  x: node.detail.diagram_x as number,
                  y: node.detail.diagram_y as number,
              }
            : { x: autoLayoutPixel(node, 'x'), y: autoLayoutPixel(node, 'y') };
    }

    // A JB without a saved spot goes halfway along the cable it sits on, so a
    // hand-arranged diagram doesn't get a stray node at the auto-layout spot.
    for (const node of allNodes.value) {
        const child = node.children[0];
        const parent = parentNodeOf(node);

        if (
            node.type !== 'jb' ||
            node.detail.diagram_x != null ||
            !child ||
            !parent ||
            child.detail.diagram_x == null
        ) {
            continue;
        }

        positions[node.key] = {
            x: snapToGrid(
                (positions[parent.key].x + positions[child.key].x) / 2,
            ),
            y: snapToGrid(
                (positions[parent.key].y + positions[child.key].y) / 2,
            ),
        };
    }
}

watch(
    () => props.olts,
    () => {
        initPositions();
        centerCanvas();
    },
    { immediate: true, deep: true },
);

function pos(node: DiagramNode, axis: 'x' | 'y'): number {
    return positions[node.key]?.[axis] ?? autoLayoutPixel(node, axis);
}

const canvasSize = computed(() => {
    const xs = allNodes.value.map((n) => pos(n, 'x'));
    const ys = allNodes.value.map((n) => pos(n, 'y'));

    return {
        width: Math.max(600, ...xs) + 160,
        height: Math.max(400, ...ys) + 100,
    };
});

const nodeTypes: { type: NodeType; label: string }[] = [
    { type: 'olt', label: 'OLT' },
    { type: 'jb', label: 'JB' },
    { type: 'odc', label: 'ODC' },
    { type: 'odp', label: 'ODP' },
    { type: 'client', label: 'Client' },
];

/** Owner-chosen node colors; saved for everyone via the legend color pickers. */
const typeColors = ref<Record<NodeType, string>>({ ...props.typeColors });
const typeColorError = ref<string | null>(null);

function nodeBoxStyle(type: NodeType): Record<string, string> {
    const color = typeColors.value[type];

    return {
        borderColor: color,
        backgroundColor: `color-mix(in srgb, ${color} 12%, transparent)`,
    };
}

function nodeDotStyle(type: NodeType): Record<string, string> {
    return { backgroundColor: typeColors.value[type] };
}

async function saveTypeColor(type: NodeType, color: string): Promise<void> {
    const previous = typeColors.value[type];
    typeColors.value = { ...typeColors.value, [type]: color };
    typeColorError.value = null;

    try {
        const response = await fetch(TopologyColorController.url(), {
            method: 'PUT',
            credentials: 'same-origin',
            headers: csrfHeaders(),
            body: JSON.stringify(typeColors.value),
        });

        if (!response.ok) {
            throw new Error();
        }
    } catch {
        typeColors.value = { ...typeColors.value, [type]: previous };
        typeColorError.value = 'Gagal menyimpan warna.';
    }
}

const statusStyle = powerStatusStyle;

const thresholds = computed(() => props.ponConfig.powerThresholds);

function powerWarning(
    label: string,
    powerDb: number | null,
    status: PowerStatus,
): string | null {
    return powerWarningText(label, powerDb, status, thresholds.value);
}

const problemNodes = computed(() =>
    allNodes.value.filter(
        (node) => node.type !== 'jb' && isProblemStatus(node.powerStatus),
    ),
);
const warningNodes = computed(() =>
    allNodes.value.filter(
        (node) => node.type !== 'jb' && node.powerStatus === 'warning',
    ),
);

const highlightCursor = reactive({
    group: '' as 'problem' | 'warning' | '',
    index: -1,
});

/**
 * Select every node in a status group and pan to the next one, so
 * repeated clicks step through the group.
 */
function highlightGroup(group: 'problem' | 'warning') {
    const nodes = group === 'problem' ? problemNodes.value : warningNodes.value;

    if (nodes.length === 0) {
        return;
    }

    highlightCursor.index =
        highlightCursor.group === group
            ? (highlightCursor.index + 1) % nodes.length
            : 0;
    highlightCursor.group = group;

    selectedKeys.clear();
    nodes.forEach((node) => selectedKeys.add(node.key));
    focusNode(nodes[highlightCursor.index]);
}

/** "2 node & 1 client" style count for the status summary. */
function countByKind(nodes: DiagramNode[]): string {
    const clients = nodes.filter((node) => node.type === 'client').length;
    const boxes = nodes.length - clients;

    return [
        boxes > 0 ? `${boxes} node` : null,
        clients > 0 ? `${clients} client` : null,
    ]
        .filter(Boolean)
        .join(' & ');
}

function focusNode(node: DiagramNode) {
    if (viewMode.value === 'map') {
        if (!topologyMap.value?.focusNode(node.key)) {
            toast.info(`${node.label} belum punya titik sendiri di peta.`);
        }

        return;
    }

    const el = viewport.value;

    if (!el) {
        return;
    }

    pan.x = el.clientWidth / 2 - pos(node, 'x') * zoom.value;
    pan.y = el.clientHeight / 2 - pos(node, 'y') * zoom.value;
}

/* ---------- Map view ---------- */

type ViewMode = 'diagram' | 'map';

const VIEW_MODE_STORAGE_KEY = 'topology-view-mode';

function savedViewMode(): ViewMode {
    try {
        return localStorage.getItem(VIEW_MODE_STORAGE_KEY) === 'map'
            ? 'map'
            : 'diagram';
    } catch {
        return 'diagram';
    }
}

/** Diagram on first render (SSR-safe); the saved choice applies once mounted. */
const viewMode = ref<ViewMode>('diagram');
const topologyMap = useTemplateRef('topologyMap');

onMounted(() => {
    viewMode.value = savedViewMode();
});

function setViewMode(mode: ViewMode) {
    viewMode.value = mode;

    try {
        localStorage.setItem(VIEW_MODE_STORAGE_KEY, mode);
    } catch {
        // Storage disabled: the switch still works for this visit.
    }

    if (mode === 'diagram') {
        nextTick(fitToScreen);
    }
}

/** Where a node sits on the map; a client falls back to its ODP port's pin. */
function mapPoint(node: DiagramNode): [number, number] | null {
    const detail = node.detail as {
        latitude?: number | null;
        longitude?: number | null;
    };
    let latitude = detail.latitude ?? null;
    let longitude = detail.longitude ?? null;

    if (isClient(node) && (latitude === null || longitude === null)) {
        const port = clientPort(node.detail as ClientLeaf)?.port;
        latitude = port?.latitude ?? null;
        longitude = port?.longitude ?? null;
    }

    return latitude === null || longitude === null
        ? null
        : [Number(latitude), Number(longitude)];
}

/**
 * Nodes with a point of their own. Like hasOwnLocation(), a point identical
 * to the parent's was copied on creation and isn't a real location, so it is
 * left off the map instead of stacking dozens of pins on the OLT.
 */
const mapLayout = computed(() => {
    const pinned: TopologyMapNode[] = [];
    let unpinned = 0;

    function walk(
        nodes: DiagramNode[],
        parentPoint: [number, number] | null,
        pinnedAncestorKey: string | null,
    ) {
        for (const node of nodes) {
            const point = mapPoint(node);
            const isOwnPoint =
                point !== null &&
                (parentPoint === null ||
                    point[0] !== parentPoint[0] ||
                    point[1] !== parentPoint[1]);

            if (isOwnPoint) {
                pinned.push({
                    key: node.key,
                    type: node.type,
                    label: node.label,
                    sublabel: node.sublabel,
                    badge: node.badge,
                    powerDb: node.powerDb,
                    powerStatus: node.powerStatus,
                    status: node.status,
                    latitude: point[0],
                    longitude: point[1],
                    parentKey: pinnedAncestorKey,
                });
            } else if (node.type !== 'jb') {
                unpinned += 1;
            }

            // A JB is only a splice on the cable, so an ODC below it is still
            // compared against the node above the JB.
            walk(
                node.children,
                node.type === 'jb' ? parentPoint : point,
                isOwnPoint ? node.key : pinnedAncestorKey,
            );
        }
    }

    walk(tree.value, null, null);

    return { pinned, unpinned };
});

const highlightKeyList = computed(() => Array.from(selectedKeys));

function openDetailByKey(key: string) {
    const node = allNodes.value.find((candidate) => candidate.key === key);

    if (node) {
        selectedKeys.clear();
        selectedKeys.add(key);
        openDetail(node);
    }
}

/* ---------- Search ---------- */

const searchQuery = ref('');
const isSearchFocused = ref(false);

const searchResults = computed(() => {
    const query = searchQuery.value.trim().toLowerCase();

    if (query === '') {
        return [];
    }

    return allNodes.value
        .filter((node) =>
            [node.label, node.code, node.sublabel].some((text) =>
                text.toLowerCase().includes(query),
            ),
        )
        .slice(0, 8);
});

/** Pan (and zoom in if needed) to a node found through the search box. */
function selectSearchResult(node: DiagramNode) {
    if (zoom.value < 1) {
        zoom.value = 1;
    }

    selectedKeys.clear();
    selectedKeys.add(node.key);
    focusNode(node);
    searchQuery.value = '';
    isSearchFocused.value = false;
}

function onSearchEnter() {
    const first = searchResults.value[0];

    if (first) {
        selectSearchResult(first);
    }
}

/* ---------- Fit to screen ---------- */

const NODE_HALF_WIDTH = 80;
const NODE_HALF_HEIGHT = 45;
const FIT_PADDING = 24;

function fitToScreen() {
    if (viewMode.value === 'map') {
        topologyMap.value?.fitAll();

        return;
    }

    const el = viewport.value;

    if (!el || allNodes.value.length === 0) {
        return;
    }

    const xs = allNodes.value.map((n) => pos(n, 'x'));
    const ys = allNodes.value.map((n) => pos(n, 'y'));
    const minX = Math.min(...xs) - NODE_HALF_WIDTH;
    const maxX = Math.max(...xs) + NODE_HALF_WIDTH;
    const minY = Math.min(...ys) - NODE_HALF_HEIGHT;
    const maxY = Math.max(...ys) + NODE_HALF_HEIGHT;

    const nextZoom = clamp(
        Math.floor(
            Math.min(
                (el.clientWidth - 2 * FIT_PADDING) / (maxX - minX),
                (el.clientHeight - 2 * FIT_PADDING) / (maxY - minY),
            ) * 100,
        ) / 100,
        MIN_ZOOM,
        1,
    );

    zoom.value = nextZoom;
    pan.x = el.clientWidth / 2 - ((minX + maxX) / 2) * nextZoom;
    pan.y = el.clientHeight / 2 - ((minY + maxY) / 2) * nextZoom;
}

/* ---------- Undo node moves ---------- */

type PositionSnapshot = { key: string; x: number; y: number }[];

const MAX_UNDO_STEPS = 20;
const undoStack = ref<PositionSnapshot[]>([]);

function pushUndo(snapshot: PositionSnapshot) {
    undoStack.value.push(snapshot);

    if (undoStack.value.length > MAX_UNDO_STEPS) {
        undoStack.value.shift();
    }
}

function undoMove() {
    const snapshot = undoStack.value.pop();

    if (!snapshot) {
        return;
    }

    for (const entry of snapshot) {
        positions[entry.key] = { x: entry.x, y: entry.y };
        const node = allNodes.value.find((n) => n.key === entry.key);

        if (node) {
            persistPosition(node);
        }
    }
}

function onUndoShortcut(event: KeyboardEvent) {
    if (
        !(event.ctrlKey || event.metaKey) ||
        event.shiftKey ||
        event.key.toLowerCase() !== 'z'
    ) {
        return;
    }

    const target = event.target as HTMLElement | null;

    if (
        target?.closest('input, textarea, select, [contenteditable="true"]') ||
        isFormOpen.value ||
        isPortFormOpen.value
    ) {
        return;
    }

    event.preventDefault();
    undoMove();
}

onMounted(() => window.addEventListener('keydown', onUndoShortcut));
onBeforeUnmount(() => window.removeEventListener('keydown', onUndoShortcut));

/* ---------- Reset layout ---------- */

const isResetLayoutOpen = ref(false);
const resetLayoutProcessing = ref(false);
const resetLayoutError = ref<string | null>(null);

function openResetLayout() {
    resetLayoutError.value = null;
    isResetLayoutOpen.value = true;
}

async function confirmResetLayout() {
    resetLayoutProcessing.value = true;
    resetLayoutError.value = null;

    try {
        const response = await fetch(TopologyPositionController.reset.url(), {
            method: 'DELETE',
            credentials: 'same-origin',
            headers: csrfHeaders(),
        });

        if (!response.ok) {
            resetLayoutError.value = 'Gagal merapikan layout.';

            return;
        }

        for (const node of allNodes.value) {
            positions[node.key] = {
                x: autoLayoutPixel(node, 'x'),
                y: autoLayoutPixel(node, 'y'),
            };
        }

        undoStack.value = [];
        isResetLayoutOpen.value = false;
        router.reload({
            only: ['olts'],
            onSuccess: () => nextTick(fitToScreen),
        });
    } catch (error) {
        console.error(error);
        resetLayoutError.value = 'Gagal merapikan layout.';
    } finally {
        resetLayoutProcessing.value = false;
    }
}

/* ---------- Field measurements & client simulation ---------- */

type MeasurementTarget = {
    url: string;
    title: string;
    simulatedDb: number | null;
};

const measurementTarget = ref<MeasurementTarget | null>(null);
const isMeasurementFormOpen = ref(false);

function recordMeasurement(target: MeasurementTarget) {
    measurementTarget.value = target;
    isMeasurementFormOpen.value = true;
}

function recordBoxMeasurement(node: DiagramNode) {
    const detail = node.detail as OdcNode | OdpNode;

    recordMeasurement({
        url:
            node.type === 'odc'
                ? PowerMeasurementController.storeForOdc.url({ odc: node.id })
                : PowerMeasurementController.storeForOdp.url({ odp: node.id }),
        title: node.label,
        simulatedDb: detail.output_db,
    });
}

function recordPortMeasurement(odp: OdpNode, port: OdpPortEntry) {
    recordMeasurement({
        url: PowerMeasurementController.storeForPort.url({ port: port.id }),
        title: `${odp.name} · Port ${port.port_number}`,
        simulatedDb: port.final_power_db,
    });
}

function reloadTopology() {
    router.reload({ only: ['olts'] });
}

/** The ODP port a client is connected to, if recorded. */
function clientPort(
    client: ClientLeaf,
): { odp: OdpNode; port: OdpPortEntry } | null {
    for (const olt of props.olts) {
        for (const odc of olt.odcs) {
            for (const odp of odc.odps) {
                const port = odp.ports.find((p) => p.client_id === client.id);

                if (port) {
                    return { odp, port };
                }
            }
        }
    }

    return null;
}

/**
 * How the selected client's power was reached: ODP splitter output,
 * minus drop cable, minus connector/splice at the client.
 */
const selectedClientPower = computed(() => {
    if (!selected.value || !isClient(selected.value)) {
        return null;
    }

    const found = clientPort(selected.value.detail as ClientLeaf);

    if (!found) {
        return null;
    }

    const breakdown = portPowerBreakdown(
        found.odp.splitter_powers,
        found.odp.output_db,
        found.port.port_number,
        found.port.cable_used_m,
        props.ponConfig,
    );

    return {
        ...breakdown,
        odp: found.odp,
        port: found.port,
        outputName: breakdown.output
            ? outputLabel(
                  breakdown.output,
                  found.odp.splitters ?? [],
                  props.ponConfig,
              )
            : null,
    };
});

const simulationOdp = ref<OdpNode | null>(null);
const isSimulationOpen = ref(false);

function openSimulation(node: DiagramNode) {
    simulationOdp.value = node.detail as OdpNode;
    isSimulationOpen.value = true;
}

const CLICK_THRESHOLD = 4;

function positionUrl(node: DiagramNode): string {
    if (node.type === 'olt') {
        return TopologyPositionController.olt.url({ olt: node.id });
    }

    if (node.type === 'jb') {
        return TopologyPositionController.jointBox.url({ jointBox: node.id });
    }

    if (node.type === 'odc') {
        return TopologyPositionController.odc.url({ odc: node.id });
    }

    if (node.type === 'odp') {
        return TopologyPositionController.odp.url({ odp: node.id });
    }

    return TopologyPositionController.client.url({ client: node.id });
}

const isCascadedOdcForm = computed(() => {
    if (formType.value !== 'odc') {
        return false;
    }

    if (formMode.value === 'create') {
        return formParentNode.value?.type === 'odc';
    }

    return (
        (formEditingNode.value?.detail as OdcNode | undefined)
            ?.parent_odc_id !== null
    );
});

/** The OLT the ODC in the form hangs from. */
const currentOlt = computed<OltNode | null>(() => {
    if (formType.value !== 'odc') {
        return null;
    }

    const oltId =
        formMode.value === 'create'
            ? formParentNode.value?.type === 'olt'
                ? (formParentNode.value.detail as OltNode).id
                : (formParentNode.value?.detail as OdcNode | undefined)?.olt_id
            : (formEditingNode.value?.detail as OdcNode | undefined)?.olt_id;

    return props.olts.find((olt) => olt.id === oltId) ?? null;
});

const currentOltPonPorts = computed<OltPonPortEntry[]>(
    () => currentOlt.value?.pon_ports ?? [],
);

/**
 * PONs an ODC can be plugged into: the OLT's active ones, plus the one it
 * already uses (even if since deactivated) so the select can still show it.
 */
const ponPortOptions = computed(() =>
    currentOltPonPorts.value
        .filter(
            (port) =>
                port.is_active || String(port.pon_number) === fPonPort.value,
        )
        .map((port) => ({
            value: String(port.pon_number),
            label: port.is_active
                ? `${currentOlt.value?.name} - Pon ${port.pon_number} (${port.output_power_dbm} dBm)`
                : `${currentOlt.value?.name} - Pon ${port.pon_number} (tidak aktif)`,
        })),
);

function csrfToken(): string {
    const match = document.cookie.match(/XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : '';
}

async function persistPosition(node: DiagramNode) {
    try {
        await fetch(positionUrl(node), {
            method: 'PATCH',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-XSRF-TOKEN': csrfToken(),
            },
            body: JSON.stringify({
                diagram_x: positions[node.key].x,
                diagram_y: positions[node.key].y,
            }),
        });
    } catch (error) {
        console.error('Gagal menyimpan posisi node', error);
    }
}

const selectedKeys = reactive(new Set<string>());

function onNodePointerDown(event: PointerEvent, node: DiagramNode) {
    if (event.button !== 0) {
        return;
    }

    const additive = event.shiftKey || event.ctrlKey || event.metaKey;
    const isGroupDrag = selectedKeys.has(node.key) && selectedKeys.size > 1;

    if (!additive && !isGroupDrag) {
        selectedKeys.clear();
    }

    const target = event.currentTarget as HTMLElement;
    target.setPointerCapture(event.pointerId);

    const dragKeys = isGroupDrag ? [...selectedKeys] : [node.key];
    const origins = new Map(
        dragKeys.map((key) => [key, { ...positions[key] }]),
    );
    const start = { x: event.clientX, y: event.clientY };
    let moved = 0;

    function onMove(moveEvent: PointerEvent) {
        if (!can('network.update')) {
            return;
        }

        const dx = (moveEvent.clientX - start.x) / zoom.value;
        const dy = (moveEvent.clientY - start.y) / zoom.value;
        moved = Math.max(moved, Math.abs(dx), Math.abs(dy));

        for (const key of dragKeys) {
            const origin = origins.get(key)!;
            positions[key] = {
                x: snapToGrid(origin.x + dx),
                y: snapToGrid(origin.y + dy),
            };
        }
    }

    function onUp() {
        target.removeEventListener('pointermove', onMove);
        target.removeEventListener('pointerup', onUp);

        if (moved > CLICK_THRESHOLD) {
            pushUndo(
                [...origins].map(([key, origin]) => ({
                    key,
                    x: origin.x,
                    y: origin.y,
                })),
            );

            for (const key of dragKeys) {
                const dragged = allNodes.value.find((n) => n.key === key);

                if (dragged) {
                    persistPosition(dragged);
                }
            }
        } else if (additive) {
            if (selectedKeys.has(node.key)) {
                selectedKeys.delete(node.key);
            } else {
                selectedKeys.add(node.key);
            }
        } else {
            selectedKeys.clear();
            openDetail(node);
        }
    }

    target.addEventListener('pointermove', onMove);
    target.addEventListener('pointerup', onUp);
}

const marquee = ref<{
    x: number;
    y: number;
    width: number;
    height: number;
} | null>(null);
const isPanning = ref(false);

function startMarquee(
    viewportEl: HTMLElement,
    rect: DOMRect,
    event: PointerEvent,
) {
    const startX = (event.clientX - rect.left - pan.x) / zoom.value;
    const startY = (event.clientY - rect.top - pan.y) / zoom.value;
    let moved = 0;

    marquee.value = { x: startX, y: startY, width: 0, height: 0 };

    function onMove(moveEvent: PointerEvent) {
        const currX = (moveEvent.clientX - rect.left - pan.x) / zoom.value;
        const currY = (moveEvent.clientY - rect.top - pan.y) / zoom.value;
        moved = Math.max(
            moved,
            Math.abs(currX - startX),
            Math.abs(currY - startY),
        );

        marquee.value = {
            x: Math.min(startX, currX),
            y: Math.min(startY, currY),
            width: Math.abs(currX - startX),
            height: Math.abs(currY - startY),
        };
    }

    function onUp() {
        viewportEl.removeEventListener('pointermove', onMove);
        viewportEl.removeEventListener('pointerup', onUp);

        if (marquee.value && moved > CLICK_THRESHOLD) {
            const box = marquee.value;

            for (const n of allNodes.value) {
                const nx = pos(n, 'x');
                const ny = pos(n, 'y');

                if (
                    nx >= box.x &&
                    nx <= box.x + box.width &&
                    ny >= box.y &&
                    ny <= box.y + box.height
                ) {
                    selectedKeys.add(n.key);
                }
            }
        }

        marquee.value = null;
    }

    viewportEl.addEventListener('pointermove', onMove);
    viewportEl.addEventListener('pointerup', onUp);
}

function startPan(viewportEl: HTMLElement, event: PointerEvent) {
    const startPanPos = { ...pan };
    const start = { x: event.clientX, y: event.clientY };
    let moved = 0;

    isPanning.value = true;

    function onMove(moveEvent: PointerEvent) {
        const dx = moveEvent.clientX - start.x;
        const dy = moveEvent.clientY - start.y;
        moved = Math.max(moved, Math.abs(dx), Math.abs(dy));
        pan.x = startPanPos.x + dx;
        pan.y = startPanPos.y + dy;
    }

    function onUp() {
        viewportEl.removeEventListener('pointermove', onMove);
        viewportEl.removeEventListener('pointerup', onUp);
        isPanning.value = false;

        if (moved <= CLICK_THRESHOLD) {
            selectedKeys.clear();
        }
    }

    viewportEl.addEventListener('pointermove', onMove);
    viewportEl.addEventListener('pointerup', onUp);
}

function onCanvasPointerDown(event: PointerEvent) {
    if (event.button !== 0) {
        return;
    }

    if ((event.target as HTMLElement).closest('button')) {
        return;
    }

    const viewportEl = event.currentTarget as HTMLElement;
    viewportEl.setPointerCapture(event.pointerId);

    if (event.shiftKey || event.ctrlKey || event.metaKey) {
        startMarquee(viewportEl, viewportEl.getBoundingClientRect(), event);
    } else {
        startPan(viewportEl, event);
    }
}

const selected = ref<DiagramNode | null>(null);
const isDetailOpen = ref(false);

function openDetail(node: DiagramNode) {
    selected.value = node;
    isDetailOpen.value = true;
}

function isOdp(node: DiagramNode): boolean {
    return node.type === 'odp';
}

function isOdc(node: DiagramNode): boolean {
    return node.type === 'odc';
}

function parentNodeOf(node: DiagramNode): DiagramNode | null {
    return (
        allNodes.value.find((candidate) =>
            candidate.children.some((child) => child.key === node.key),
        ) ?? null
    );
}

/**
 * Whether an ODC/ODP has its own pinned point. Nodes created before the pin
 * existed simply copied their parent's coordinates, so a point identical to
 * the parent's is treated as "not set yet".
 */
function hasOwnLocation(node: DiagramNode): boolean {
    const detail = node.detail as OdcNode | OdpNode;

    if (detail.latitude == null || detail.longitude == null) {
        return false;
    }

    let parentNode = parentNodeOf(node);

    while (parentNode?.type === 'jb') {
        parentNode = parentNodeOf(parentNode);
    }

    const parent = parentNode?.detail as
        OltNode | OdcNode | OdpNode | undefined;

    return (
        !parent ||
        parent.latitude !== detail.latitude ||
        parent.longitude !== detail.longitude
    );
}

function isClient(node: DiagramNode): boolean {
    return node.type === 'client';
}

type ContextMenuState = { x: number; y: number; node: DiagramNode | null };

const contextMenu = ref<ContextMenuState | null>(null);

function openContextMenu(event: MouseEvent, node: DiagramNode | null) {
    event.preventDefault();
    contextMenu.value = { x: event.clientX, y: event.clientY, node };
}

function closeContextMenu() {
    contextMenu.value = null;
}

function openClientInDataPage(node: DiagramNode) {
    contextMenu.value = null;
    router.visit(clientsIndex.url({ query: { edit: node.id } }));
}

onMounted(() => {
    document.addEventListener('click', closeContextMenu);
    document.addEventListener('scroll', closeContextMenu, true);
});
onBeforeUnmount(() => {
    document.removeEventListener('click', closeContextMenu);
    document.removeEventListener('scroll', closeContextMenu, true);
});

const DEFAULT_LAT = -8.0954;
const DEFAULT_LNG = 112.1609;

const isFormOpen = ref(false);
const formMode = ref<'create' | 'edit'>('create');
const formType = ref<NodeType>('olt');

const formEditingNode = ref<DiagramNode | null>(null);
const formParentNode = ref<DiagramNode | null>(null);
const formProcessing = ref(false);
const formError = ref<string | null>(null);

const fCode = ref('');
const fName = ref('');
const fAddress = ref('');
const fNotes = ref('');
/** ODC/ODP pin; left empty it falls back to the parent's point. */
const fLatitude = ref<number | null>(null);
const fLongitude = ref<number | null>(null);
const fPhoto = ref<File | null>(null);
const fPhotoPreview = ref<string | null>(null);
const fExistingPhoto = ref<string | null>(null);
const fRemovePhoto = ref(false);

function onNodePhotoChange(event: Event) {
    const input = event.target as HTMLInputElement;

    if (fPhotoPreview.value) {
        URL.revokeObjectURL(fPhotoPreview.value);
    }

    fPhoto.value = input.files?.[0] ?? null;
    fPhotoPreview.value = fPhoto.value
        ? URL.createObjectURL(fPhoto.value)
        : null;
    fRemovePhoto.value = false;
}
const fStatus = ref<'active' | 'inactive'>('active');
const fPonPort = ref('');
/** OLT form: one row per PON (row N is PON N). */
const fPonRows = ref<PonPortRow[]>([]);
const fSplitters = ref<Splitter[]>([]);
const fFeedOutput = ref('');
const fFeederCable = ref('');
const fConnectorCount = ref('');
const fSpliceCount = ref('');

const AUTO_FEED = 'auto';

/** The ODC/ODP whose splitter output feeds the box in the form. */
const formFeederNode = computed<OdcNode | OdpNode | null>(() => {
    if (formType.value === 'olt') {
        return null;
    }

    if (formMode.value === 'create') {
        const parent = formParentNode.value;

        return parent?.type === 'odc' || parent?.type === 'odp'
            ? (parent.detail as OdcNode | OdpNode)
            : null;
    }

    const detail = formEditingNode.value?.detail;

    if (!detail) {
        return null;
    }

    const parentKey =
        formType.value === 'odc'
            ? (detail as OdcNode).parent_odc_id !== null
                ? `odc-${(detail as OdcNode).parent_odc_id}`
                : null
            : (detail as OdpNode).parent_odp_id !== null
              ? `odp-${(detail as OdpNode).parent_odp_id}`
              : `odc-${(detail as OdpNode).odc_id}`;

    return parentKey
        ? ((allNodes.value.find((n) => n.key === parentKey)?.detail as
              OdcNode | OdpNode | undefined) ?? null)
        : null;
});

/** Feeder outputs already patched into another ODC/ODP, mapped to that box's code. */
const usedFeedOutputs = computed<Map<string, string>>(() => {
    const used = new Map<string, string>();
    const feeder = formFeederNode.value;

    if (!feeder) {
        return used;
    }

    const feederNode = allNodes.value.find((n) => n.detail === feeder);

    for (const child of realChildren(feederNode)) {
        if (child.type !== 'odc' && child.type !== 'odp') {
            continue;
        }

        if (child.key === formEditingNode.value?.key) {
            continue;
        }

        const output = (child.detail as OdcNode | OdpNode).feed_output;

        if (output) {
            used.set(output, child.code);
        }
    }

    return used;
});

/** Outputs of the feeder box this one can be patched into; taken ones are disabled. */
const feedOutputOptions = computed(() =>
    (formFeederNode.value?.splitter_powers ?? []).flatMap((splitter) =>
        splitter.outputs
            .filter((o) => o.role !== 'split')
            .map((o) => {
                const usedBy = usedFeedOutputs.value.get(o.output);

                return {
                    value: o.output,
                    disabled: usedBy !== undefined,
                    label: `${outputLabel(o.output, formFeederNode.value?.splitters ?? [], props.ponConfig)} · ${o.power ?? '-'} dBm${o.role === 'pass' ? ' (jalur lanjut)' : ''}${usedBy ? ` · dipakai ${usedBy}` : ''}`,
                };
            }),
    ),
);

/** Power arriving at the box before its own feeder cable. */
const formSourceDb = computed<number | null>(() => {
    if (formType.value === 'odc' && !isCascadedOdcForm.value) {
        const pon = currentOltPonPorts.value.find(
            (port) => String(port.pon_number) === fPonPort.value,
        );

        return pon?.is_active && pon.output_power_dbm !== null
            ? Number(pon.output_power_dbm)
            : null;
    }

    const feeder = formFeederNode.value;

    if (!feeder) {
        return null;
    }

    const feed = fFeedOutput.value === AUTO_FEED ? null : fFeedOutput.value;

    return (
        powerAt(feeder.splitter_powers, feed) ??
        feeder.next_db ??
        feeder.output_db
    );
});

function optionalNumber(value: string): number | null {
    return value === '' ? null : Number(value);
}

const formInputDb = computed<number | null>(() =>
    boxInputDb(
        formSourceDb.value,
        optionalNumber(fFeederCable.value),
        optionalNumber(fConnectorCount.value),
        optionalNumber(fSpliceCount.value),
        props.ponConfig,
    ),
);

/** Feeder cable + connector/splice loss, shown under the form inputs. */
const formEntryLoss = computed(() => ({
    cable: cableLossDb(optionalNumber(fFeederCable.value), props.ponConfig),
    joints: boxJointLossDb(
        optionalNumber(fConnectorCount.value),
        optionalNumber(fSpliceCount.value),
        props.ponConfig,
    ),
}));

const formChain = computed(() =>
    computeChain(formInputDb.value, fSplitters.value, props.ponConfig),
);

const splitterRatioCapacity = computed<number | null>(() =>
    formChain.value.clientOutputs.length > 0
        ? formChain.value.clientOutputs.length
        : null,
);

/** Outputs of earlier splitters still free to feed splitter `index`. */
const formOutputStatus = computed(() =>
    powerStatus(
        formChain.value.outputDb,
        props.ponConfig,
        formType.value === 'odp',
    ),
);
const formNextStatus = computed(() =>
    powerStatus(formChain.value.nextDb, props.ponConfig, false),
);

const formPowerWarnings = computed(() =>
    formType.value === 'olt'
        ? []
        : [
              {
                  status: formOutputStatus.value,
                  text: powerWarning(
                      'Power keluar',
                      formChain.value.outputDb,
                      formOutputStatus.value,
                  ),
              },
              {
                  status: formNextStatus.value,
                  text: powerWarning(
                      'Power ke ODP berikutnya',
                      formChain.value.nextDb,
                      formNextStatus.value,
                  ),
              },
          ].filter((warning) => warning.text !== null),
);

const splitterMode = ref<'simple' | 'advanced'>('simple');
const splitterPresets = computed(() => availablePresets(props.ponConfig));
const activePresetId = computed(
    () => matchingPreset(fSplitters.value, props.ponConfig)?.id ?? null,
);

function applyPreset(preset: SplitterPreset) {
    fSplitters.value = preset.splitters.map((splitter) => ({ ...splitter }));
}

function splitterSourceOptions(index: number): string[] {
    const earlier = fSplitters.value.slice(0, index);
    const usedByOthers = new Set(
        fSplitters.value
            .filter((_, i) => i !== index)
            .map((s) => s.from)
            .filter((from): from is string => from !== null),
    );

    return earlier
        .flatMap((splitter) => outputNames(splitter, props.ponConfig))
        .filter((output) => !usedByOthers.has(output));
}

const allSplitterRatios = computed(() => [
    ...props.ponConfig.splitterRatioOptions,
    ...props.ponConfig.splitterPlcOptions,
]);

/** Splitter output ("B.3") that physical port N of an ODP maps to. */
function portOutput(odp: OdpNode, portNumber: number): string | null {
    return clientOutputsOf(odp.splitter_powers)[portNumber - 1] ?? null;
}

function feederDescription(node: OdcNode | OdpNode): string {
    const cable =
        node.feeder_cable_m !== null ? ` · kabel ${node.feeder_cable_m} m` : '';

    return `${node.feed_output ? `Output ${node.feed_output}` : 'Otomatis'}${cable}`;
}

function setSplitterSource(splitter: Splitter, value: unknown) {
    splitter.from = value === 'input' || !value ? null : String(value);
}

function outputRoleClass(role: SplitterOutputRole): string {
    return {
        split: 'bg-muted text-muted-foreground line-through',
        pass: 'bg-amber-500/15 text-amber-600 dark:text-amber-400',
        client: 'bg-sky-500/15 text-sky-600 dark:text-sky-400',
    }[role];
}

function outputRoleTitle(role: SplitterOutputRole): string {
    return {
        split: 'Masuk ke splitter lain',
        pass: 'Jalur lanjut ke ODC/ODP berikutnya',
        client: 'Port client',
    }[role];
}

function addSplitter() {
    const last = fSplitters.value.at(-1);
    const freeFromLast = last
        ? splitterSourceOptions(fSplitters.value.length).find((o) =>
              o.startsWith(`${last.key}.`),
          )
        : undefined;

    fSplitters.value.push({
        key: nextSplitterKey(fSplitters.value),
        ratio: '1:8',
        from: freeFromLast ?? null,
    });
}

function removeSplitter(index: number) {
    const removed = fSplitters.value[index];
    fSplitters.value.splice(index, 1);

    for (const splitter of fSplitters.value) {
        if (splitter.from?.startsWith(`${removed.key}.`)) {
            splitter.from = null;
        }
    }
}

/** When a ratio shrinks (1:8 → 1:4), drop links to outputs that vanished. */
watch(
    () => fSplitters.value.map((s) => `${s.key}=${s.ratio}`).join(','),
    () => {
        fSplitters.value.forEach((splitter, index) => {
            if (
                splitter.from !== null &&
                !splitterSourceOptions(index).includes(splitter.from)
            ) {
                splitter.from = null;
            }
        });
    },
);

function resetFormFields() {
    fCode.value = '';
    fName.value = '';
    fAddress.value = '';
    fNotes.value = '';
    fLatitude.value = null;
    fLongitude.value = null;
    fPhoto.value = null;

    if (fPhotoPreview.value) {
        URL.revokeObjectURL(fPhotoPreview.value);
    }

    fPhotoPreview.value = null;
    fExistingPhoto.value = null;
    fRemovePhoto.value = false;
    fStatus.value = 'active';
    fPonPort.value = '';
    fPonRows.value = [];
    fSplitters.value = [];
    fFeedOutput.value = AUTO_FEED;
    fFeederCable.value = '';
    fConnectorCount.value = '';
    fSpliceCount.value = '';
    formError.value = null;
    splitterMode.value = 'simple';
}

function openCreateForm(type: NodeType, parent: DiagramNode | null) {
    formMode.value = 'create';
    formType.value = type;
    formParentNode.value = parent;
    formEditingNode.value = null;
    resetFormFields();
    isFormOpen.value = true;
    closeContextMenu();
}

/**
 * Same actions as the right-click menu, reachable from the node detail
 * panel so they work on touch screens too.
 */
function addChildFromDetail(type: 'odc' | 'odp') {
    if (!selected.value) {
        return;
    }

    const parent = selected.value;
    isDetailOpen.value = false;
    openCreateForm(type, parent);
}

function editFromDetail() {
    if (!selected.value) {
        return;
    }

    const node = selected.value;
    isDetailOpen.value = false;
    openEditForm(node);
}

/* ---------- Joint box (JB) ---------- */

const isJointBoxFormOpen = ref(false);

/** Every JB on the map, so a new one can share an existing JB's location. */
const allJointBoxes = computed<JointBoxEntry[]>(() =>
    props.olts.flatMap((olt) =>
        olt.odcs.flatMap((odc) => (odc.joint_box ? [odc.joint_box] : [])),
    ),
);
const jointBoxTargetOdc = ref<{ id: number; name: string } | null>(null);
const jointBoxEditing = ref<JointBoxEntry | null>(null);

function fiberSwatch(color: string | null): Record<string, string> {
    return {
        backgroundColor:
            (color && props.jointBoxConfig.fiberColors[color]?.hex) || '#999',
    };
}

function fiberLabel(color: string | null): string {
    return (color && props.jointBoxConfig.fiberColors[color]?.label) || '-';
}

/** Put a JB on the cable that feeds this ODC. */
function openCreateJointBox(odcNode: DiagramNode) {
    jointBoxTargetOdc.value = { id: odcNode.id, name: odcNode.label };
    jointBoxEditing.value = null;
    isDetailOpen.value = false;
    closeContextMenu();
    isJointBoxFormOpen.value = true;
}

function openEditJointBox(jbNode: DiagramNode) {
    jointBoxTargetOdc.value = null;
    jointBoxEditing.value = jbNode.detail as JointBoxEntry;
    isDetailOpen.value = false;
    closeContextMenu();
    isJointBoxFormOpen.value = true;
}

function canAddJointBox(node: DiagramNode | null): boolean {
    return (
        node?.type === 'odc' &&
        (node.detail as OdcNode).joint_box === null &&
        can('network.create')
    );
}

function openEditForm(node: DiagramNode) {
    if (node.type === 'jb') {
        openEditJointBox(node);

        return;
    }

    formMode.value = 'edit';
    formType.value = node.type;
    formEditingNode.value = node;
    formParentNode.value = null;
    resetFormFields();

    fCode.value = node.code;
    fName.value = node.label;
    fStatus.value = node.status === 'inactive' ? 'inactive' : 'active';

    if (node.type === 'olt') {
        const olt = node.detail as OltNode;
        fAddress.value = olt.address ?? '';
        fNotes.value = olt.notes ?? '';
        fLatitude.value = olt.latitude;
        fLongitude.value = olt.longitude;
        fPonRows.value = ponRowsFrom(olt.pon_ports);
    }

    if (node.type === 'odc') {
        const odc = node.detail as OdcNode;
        fAddress.value = odc.address ?? '';
        fExistingPhoto.value = odc.foto_link;

        if (hasOwnLocation(node)) {
            fLatitude.value = odc.latitude;
            fLongitude.value = odc.longitude;
        }

        fNotes.value = odc.notes ?? '';
        fPonPort.value = odc.pon_port !== null ? String(odc.pon_port) : '';
        fSplitters.value = (odc.splitters ?? []).map((splitter) => ({
            ...splitter,
        }));
        fFeedOutput.value = odc.feed_output ?? AUTO_FEED;
        fFeederCable.value =
            odc.feeder_cable_m !== null ? String(odc.feeder_cable_m) : '';
        fConnectorCount.value =
            odc.connector_count !== null ? String(odc.connector_count) : '';
        fSpliceCount.value =
            odc.splice_count !== null ? String(odc.splice_count) : '';
    }

    if (node.type === 'odp') {
        const odp = node.detail as OdpNode;
        fAddress.value = odp.address ?? '';
        fExistingPhoto.value = odp.foto_link;

        if (hasOwnLocation(node)) {
            fLatitude.value = odp.latitude;
            fLongitude.value = odp.longitude;
        }

        fNotes.value = odp.notes ?? '';
        fSplitters.value = (odp.splitters ?? []).map((splitter) => ({
            ...splitter,
        }));
        fFeedOutput.value = odp.feed_output ?? AUTO_FEED;
        fFeederCable.value =
            odp.feeder_cable_m !== null ? String(odp.feeder_cable_m) : '';
        fConnectorCount.value =
            odp.connector_count !== null ? String(odp.connector_count) : '';
        fSpliceCount.value =
            odp.splice_count !== null ? String(odp.splice_count) : '';
    }

    splitterMode.value =
        fSplitters.value.length === 0 ||
        matchingPreset(fSplitters.value, props.ponConfig)
            ? 'simple'
            : 'advanced';

    isFormOpen.value = true;
    closeContextMenu();
}

function csrfHeaders(): HeadersInit {
    return {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'X-XSRF-TOKEN': csrfToken(),
    };
}

watch(
    () => props.olts,
    () => {
        if (formEditingNode.value) {
            const updated = allNodes.value.find(
                (n) => n.key === formEditingNode.value?.key,
            );

            if (updated) {
                formEditingNode.value = updated;
            }
        }

        if (selected.value) {
            const updated = allNodes.value.find(
                (n) => n.key === selected.value?.key,
            );

            if (updated) {
                selected.value = updated;
            }
        }
    },
);

const isPortFormOpen = ref(false);
const portFormMode = ref<'create' | 'edit'>('create');
const portFormOdp = ref<DiagramNode | null>(null);
const portFormEditing = ref<OdpPortEntry | null>(null);
const portFormProcessing = ref(false);
const portFormError = ref<string | null>(null);

const pPortNumber = ref('');
const pLabel = ref('');
const pClientAddress = ref('');
const pLatitude = ref('');
const pLongitude = ref('');
const pCableBrought = ref('');
const pCableRemaining = ref('');
const pSpliceNotes = ref('');
const pFoto = ref<File | null>(null);

function resetPortFormFields() {
    pPortNumber.value = '';
    pLabel.value = '';
    pClientAddress.value = '';
    pLatitude.value = '';
    pLongitude.value = '';
    pCableBrought.value = '';
    pCableRemaining.value = '';
    pSpliceNotes.value = '';
    pFoto.value = null;
    portFormError.value = null;
}

function openCreatePortForm(odpNode: DiagramNode) {
    portFormMode.value = 'create';
    portFormOdp.value = odpNode;
    portFormEditing.value = null;
    resetPortFormFields();

    const usedNumbers = (odpNode.detail as OdpNode).ports.map(
        (p) => p.port_number,
    );
    let next = 1;

    while (usedNumbers.includes(next)) {
        next += 1;
    }

    pPortNumber.value = String(next);

    isPortFormOpen.value = true;
}

function openEditPortForm(odpNode: DiagramNode, port: OdpPortEntry) {
    portFormMode.value = 'edit';
    portFormOdp.value = odpNode;
    portFormEditing.value = port;
    resetPortFormFields();

    pPortNumber.value = String(port.port_number);
    pLabel.value = port.label ?? '';
    pClientAddress.value = port.client_address ?? '';
    pLatitude.value = port.latitude !== null ? String(port.latitude) : '';
    pLongitude.value = port.longitude !== null ? String(port.longitude) : '';
    pCableBrought.value =
        port.cable_brought_m !== null ? String(port.cable_brought_m) : '';
    pCableRemaining.value =
        port.cable_remaining_m !== null ? String(port.cable_remaining_m) : '';
    pSpliceNotes.value = port.splice_notes ?? '';

    isPortFormOpen.value = true;
}

/** Estimated power at the client's ONT while the port form is edited. */
const portFormPowerDb = computed(() => {
    const odp = portFormOdp.value?.detail as OdpNode | undefined;
    const portNumber = Number(pPortNumber.value);

    if (!odp || !Number.isInteger(portNumber) || portNumber < 1) {
        return null;
    }

    const brought = optionalNumber(pCableBrought.value);
    const remaining = optionalNumber(pCableRemaining.value);
    const cableUsed =
        brought !== null && remaining !== null && remaining <= brought
            ? brought - remaining
            : null;

    return portFinalPowerDb(
        odp.splitter_powers,
        odp.output_db,
        portNumber,
        cableUsed,
        props.ponConfig,
    );
});

const portFormPowerStatus = computed(() =>
    powerStatus(portFormPowerDb.value, props.ponConfig),
);

const portFormPowerWarning = computed(() =>
    powerWarning(
        'Perkiraan daya di client',
        portFormPowerDb.value,
        portFormPowerStatus.value,
    ),
);

function onFotoChange(event: Event) {
    const input = event.target as HTMLInputElement;
    pFoto.value = input.files?.[0] ?? null;
}

async function submitPortForm() {
    if (!portFormOdp.value) {
        return;
    }

    portFormProcessing.value = true;
    portFormError.value = null;

    const formData = new FormData();
    formData.append('port_number', pPortNumber.value);

    if (pLabel.value) {
        formData.append('label', pLabel.value);
    }

    if (pClientAddress.value) {
        formData.append('client_address', pClientAddress.value);
    }

    if (pLatitude.value) {
        formData.append('latitude', pLatitude.value);
    }

    if (pLongitude.value) {
        formData.append('longitude', pLongitude.value);
    }

    if (pCableBrought.value) {
        formData.append('cable_brought_m', pCableBrought.value);
    }

    if (pCableRemaining.value) {
        formData.append('cable_remaining_m', pCableRemaining.value);
    }

    if (pSpliceNotes.value) {
        formData.append('splice_notes', pSpliceNotes.value);
    }

    if (pFoto.value) {
        formData.append('foto', pFoto.value);
    }

    const odpId = portFormOdp.value.id;
    let url: string;

    if (portFormMode.value === 'create') {
        url = OdpPortController.store.url({ odp: odpId });
    } else {
        formData.append('_method', 'PUT');
        url = OdpPortController.update.url({
            odp: odpId,
            port: portFormEditing.value!.id,
        });
    }

    try {
        const response = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-XSRF-TOKEN': csrfToken(),
            },
            body: formData,
        });

        const data = await response.json().catch(() => null);

        if (!response.ok) {
            const firstFieldError = data?.errors
                ? (Object.values(data.errors)[0] as string[] | undefined)?.[0]
                : null;
            portFormError.value =
                firstFieldError ?? data?.message ?? 'Gagal menyimpan data.';

            return;
        }

        isPortFormOpen.value = false;
        router.reload({ only: ['olts'] });
    } catch (error) {
        console.error(error);
        portFormError.value = 'Gagal menyimpan data.';
    } finally {
        portFormProcessing.value = false;
    }
}

async function destroyPort(odpNode: DiagramNode, port: OdpPortEntry) {
    if (
        !(await confirmAction({
            title: `Hapus sambungan Port ${port.port_number}?`,
            confirmLabel: 'Hapus',
            destructive: true,
        }))
    ) {
        return;
    }

    await fetch(
        OdpPortController.destroy.url({ odp: odpNode.id, port: port.id }),
        {
            method: 'DELETE',
            credentials: 'same-origin',
            headers: csrfHeaders(),
        },
    );

    router.reload({ only: ['olts'] });
}

async function submitForm() {
    formProcessing.value = true;
    formError.value = null;

    const payload: Record<string, unknown> = {
        code: fCode.value,
        name: fName.value,
        address: fAddress.value || null,
        notes: fNotes.value || null,
        status: fStatus.value,
    };

    let url = '';
    let method = 'POST';

    if (formType.value === 'olt') {
        const existing =
            formMode.value === 'edit'
                ? (formEditingNode.value!.detail as OltNode)
                : null;

        payload.latitude = fLatitude.value ?? existing?.latitude ?? DEFAULT_LAT;
        payload.longitude =
            fLongitude.value ?? existing?.longitude ?? DEFAULT_LNG;
        payload.pon_ports = fPonRows.value.map((row) => ({
            is_active: row.is_active,
            output_power_dbm:
                row.is_active && row.output_power_dbm !== ''
                    ? Number(row.output_power_dbm)
                    : null,
        }));

        url =
            formMode.value === 'create'
                ? OltController.store.url()
                : OltController.update.url({ olt: formEditingNode.value!.id });
        method = formMode.value === 'create' ? 'POST' : 'PUT';
    } else if (formType.value === 'odc') {
        const parent =
            formMode.value === 'create' ? formParentNode.value : null;
        const existing =
            formMode.value === 'edit'
                ? (formEditingNode.value!.detail as OdcNode)
                : null;

        const parentOltDetail =
            parent?.type === 'olt' ? (parent.detail as OltNode) : null;
        const parentOdcDetail =
            parent?.type === 'odc' ? (parent.detail as OdcNode) : null;

        payload.olt_id =
            parentOltDetail?.id ?? parentOdcDetail?.olt_id ?? existing?.olt_id;
        payload.parent_odc_id = parent
            ? (parentOdcDetail?.id ?? null)
            : (existing?.parent_odc_id ?? null);
        payload.latitude =
            fLatitude.value ??
            parentOltDetail?.latitude ??
            parentOdcDetail?.latitude ??
            existing?.latitude;
        payload.longitude =
            fLongitude.value ??
            parentOltDetail?.longitude ??
            parentOdcDetail?.longitude ??
            existing?.longitude;
        payload.capacity_ports =
            splitterRatioCapacity.value ?? existing?.capacity_ports ?? 8;
        payload.pon_port = fPonPort.value ? Number(fPonPort.value) : null;
        payload.splitters = fSplitters.value;
        payload.feed_output =
            fFeedOutput.value === AUTO_FEED ? null : fFeedOutput.value;
        payload.feeder_cable_m = fFeederCable.value
            ? Number(fFeederCable.value)
            : null;
        payload.connector_count = optionalNumber(fConnectorCount.value);
        payload.splice_count = optionalNumber(fSpliceCount.value);

        url =
            formMode.value === 'create'
                ? OdcController.store.url()
                : OdcController.update.url({ odc: formEditingNode.value!.id });
        method = formMode.value === 'create' ? 'POST' : 'PUT';
    } else {
        const parent =
            formMode.value === 'create' ? formParentNode.value! : null;
        const existing =
            formMode.value === 'edit'
                ? (formEditingNode.value!.detail as OdpNode)
                : null;

        const parentOdcId =
            parent?.type === 'odc' ? (parent.detail as OdcNode).id : undefined;
        const parentOdpDetail =
            parent?.type === 'odp' ? (parent.detail as OdpNode) : null;

        payload.odc_id =
            parentOdcId ?? parentOdpDetail?.odc_id ?? existing?.odc_id;
        payload.parent_odp_id = parent
            ? (parentOdpDetail?.id ?? null)
            : (existing?.parent_odp_id ?? null);
        payload.latitude =
            fLatitude.value ??
            (parent?.detail as OdcNode | OdpNode | undefined)?.latitude ??
            existing?.latitude;
        payload.longitude =
            fLongitude.value ??
            (parent?.detail as OdcNode | OdpNode | undefined)?.longitude ??
            existing?.longitude;
        payload.capacity_ports =
            splitterRatioCapacity.value ?? existing?.capacity_ports ?? 8;
        payload.splitters = fSplitters.value;
        payload.feed_output =
            fFeedOutput.value === AUTO_FEED ? null : fFeedOutput.value;
        payload.feeder_cable_m = fFeederCable.value
            ? Number(fFeederCable.value)
            : null;
        payload.connector_count = optionalNumber(fConnectorCount.value);
        payload.splice_count = optionalNumber(fSpliceCount.value);

        url =
            formMode.value === 'create'
                ? OdpController.store.url()
                : OdpController.update.url({ odp: formEditingNode.value!.id });
        method = formMode.value === 'create' ? 'POST' : 'PUT';
    }

    try {
        const response = await fetch(url, {
            method,
            credentials: 'same-origin',
            headers: csrfHeaders(),
            body: JSON.stringify(payload),
        });

        if (!response.ok) {
            const data = await response.json().catch(() => null);
            const firstFieldError = data?.errors
                ? (Object.values(data.errors)[0] as string[] | undefined)?.[0]
                : null;
            formError.value =
                firstFieldError ?? data?.message ?? 'Gagal menyimpan data.';
            formProcessing.value = false;

            return;
        }

        const saved = await response.json().catch(() => null);
        const savedId: number | undefined =
            saved?.odc?.id ?? saved?.odp?.id ?? formEditingNode.value?.id;

        const savedType = formType.value;

        if (
            (savedType === 'odc' || savedType === 'odp') &&
            savedId !== undefined
        ) {
            const photoError = await syncNodePhoto(savedType, savedId);

            // The node itself is saved either way; retrying from a still-open
            // "create" form would add it twice, so report the photo problem
            // and let them re-upload it from Edit.
            if (photoError) {
                toast.error(photoError);
            }
        }

        isFormOpen.value = false;
        formProcessing.value = false;
        router.reload({ only: ['olts'] });
    } catch (error) {
        console.error(error);
        formError.value = 'Gagal menyimpan data.';
        formProcessing.value = false;
    }
}

/**
 * Upload the picked location photo, or remove the current one, after the
 * ODC/ODP itself was saved. Returns an error message, or null when fine.
 */
async function syncNodePhoto(
    type: 'odc' | 'odp',
    id: number,
): Promise<string | null> {
    if (!fPhoto.value && !fRemovePhoto.value) {
        return null;
    }

    const url = fPhoto.value
        ? type === 'odc'
            ? NodePhotoController.storeOdc.url({ odc: id })
            : NodePhotoController.storeOdp.url({ odp: id })
        : type === 'odc'
          ? NodePhotoController.destroyOdc.url({ odc: id })
          : NodePhotoController.destroyOdp.url({ odp: id });

    const body = new FormData();

    if (fPhoto.value) {
        body.append('foto', fPhoto.value);
    }

    const response = await fetch(url, {
        method: fPhoto.value ? 'POST' : 'DELETE',
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'X-XSRF-TOKEN': csrfToken() },
        body: fPhoto.value ? body : undefined,
    }).catch(() => null);

    if (response?.ok) {
        return null;
    }

    const data = await response?.json().catch(() => null);
    const firstFieldError = data?.errors
        ? (Object.values(data.errors)[0] as string[] | undefined)?.[0]
        : null;

    return `Data tersimpan, tapi foto lokasi gagal diunggah: ${firstFieldError ?? data?.message ?? 'coba lagi lewat Edit.'}`;
}

const deleteTarget = ref<DiagramNode | null>(null);
const deleteProcessing = ref(false);
const deleteError = ref<string | null>(null);

const isDeleteOpen = computed({
    get: () => deleteTarget.value !== null,
    set: (open: boolean) => {
        if (!open) {
            deleteTarget.value = null;
        }
    },
});

/**
 * What lives under the node about to be deleted, and whether the server
 * will refuse (mirrors the checks in the Olt/Odc/OdpController destroy).
 */
const deleteImpact = computed(() => {
    const node = deleteTarget.value;

    if (!node) {
        return null;
    }

    if (node.type === 'jb') {
        return {
            odc: 0,
            odp: 0,
            client: 0,
            blockedReason: null,
            consequences: [
                'ODC di bawahnya tetap ada dan tersambung langsung ke node di atas JB.',
            ],
        };
    }

    const descendants = flatten(node.children);
    const countOf = (type: NodeType) =>
        descendants.filter((d) => d.type === type).length;
    const consequences: string[] = [];
    let blockedReason: string | null = null;

    if (node.type === 'olt' && (node.detail as OltNode).odcs.length > 0) {
        blockedReason =
            'OLT masih memiliki ODC. Hapus atau pindahkan ODC di bawahnya dulu.';
    }

    if (node.type === 'odc') {
        if ((node.detail as OdcNode).odps.length > 0) {
            blockedReason =
                'ODC masih memiliki ODP. Hapus atau pindahkan ODP di bawahnya dulu.';
        } else if (realChildren(node).some((child) => child.type === 'odc')) {
            blockedReason =
                'ODC masih memiliki ODC turunan. Hapus ODC turunan dulu.';
        }
    }

    if (node.type === 'odp') {
        const odp = node.detail as OdpNode;

        if (odp.clients.length > 0) {
            blockedReason = `ODP masih memiliki ${odp.clients.length} client. Pindahkan client ke ODP lain dulu.`;
        } else {
            const childOdps = realChildren(node).filter(
                (child) => child.type === 'odp',
            ).length;

            if (childOdps > 0) {
                consequences.push(
                    `${childOdps} ODP turunan akan dipindah langsung ke bawah ODC.`,
                );
            }

            if (odp.ports.length > 0) {
                consequences.push(
                    `${odp.ports.length} data sambungan client (port) ikut terhapus.`,
                );
            }
        }
    }

    return {
        odc: countOf('odc'),
        odp: countOf('odp'),
        client: countOf('client'),
        blockedReason,
        consequences,
    };
});

function destroyNode(node: DiagramNode) {
    closeContextMenu();
    deleteError.value = null;
    deleteTarget.value = node;
}

async function confirmDelete() {
    const node = deleteTarget.value;

    if (!node) {
        return;
    }

    deleteProcessing.value = true;
    deleteError.value = null;

    const url =
        node.type === 'olt'
            ? OltController.destroy.url({ olt: node.id })
            : node.type === 'jb'
              ? JointBoxController.destroy.url({ jointBox: node.id })
              : node.type === 'odc'
                ? OdcController.destroy.url({ odc: node.id })
                : OdpController.destroy.url({ odp: node.id });

    try {
        const response = await fetch(url, {
            method: 'DELETE',
            credentials: 'same-origin',
            headers: csrfHeaders(),
        });

        const data = await response.json().catch(() => null);

        if (!response.ok) {
            deleteError.value = data?.message ?? 'Gagal menghapus data.';

            return;
        }

        if (selected.value?.key === node.key) {
            isDetailOpen.value = false;
        }

        deleteTarget.value = null;
        router.reload({ only: ['olts'] });
    } catch (error) {
        console.error(error);
        deleteError.value = 'Gagal menghapus data.';
    } finally {
        deleteProcessing.value = false;
    }
}

const viewport = useTemplateRef('viewport');
const zoom = ref(1);
const pan = reactive({ x: 0, y: 0 });

function zoomTo(nextZoom: number, atX: number, atY: number) {
    const prevZoom = zoom.value;

    if (nextZoom === prevZoom) {
        return;
    }

    const contentX = (atX - pan.x) / prevZoom;
    const contentY = (atY - pan.y) / prevZoom;

    zoom.value = nextZoom;
    pan.x = atX - contentX * nextZoom;
    pan.y = atY - contentY * nextZoom;
}

function zoomButton(direction: 1 | -1) {
    const el = viewport.value;
    const center = el
        ? { x: el.clientWidth / 2, y: el.clientHeight / 2 }
        : { x: 0, y: 0 };

    zoomTo(
        clamp(
            Math.round((zoom.value + direction * ZOOM_STEP) * 100) / 100,
            MIN_ZOOM,
            MAX_ZOOM,
        ),
        center.x,
        center.y,
    );
}

function zoomIn() {
    zoomButton(1);
}

function zoomOut() {
    zoomButton(-1);
}

function onWheel(event: WheelEvent) {
    const el = viewport.value;

    if (!el) {
        return;
    }

    event.preventDefault();

    if (event.ctrlKey || event.metaKey) {
        const rect = el.getBoundingClientRect();
        const nextZoom = clamp(
            Math.round(
                (zoom.value + (event.deltaY < 0 ? ZOOM_STEP : -ZOOM_STEP)) *
                    100,
            ) / 100,
            MIN_ZOOM,
            MAX_ZOOM,
        );

        zoomTo(nextZoom, event.clientX - rect.left, event.clientY - rect.top);

        return;
    }

    pan.x -= event.deltaX;
    pan.y -= event.deltaY;
}

function centerCanvas() {
    if (hasCentered.value) {
        return;
    }

    nextTick(() => {
        const el = viewport.value;

        if (!el || allNodes.value.length === 0) {
            return;
        }

        const xs = allNodes.value.map((n) => pos(n, 'x'));
        const ys = allNodes.value.map((n) => pos(n, 'y'));
        const centerX = (Math.min(...xs) + Math.max(...xs)) / 2;
        const centerY = (Math.min(...ys) + Math.max(...ys)) / 2;

        hasCentered.value = true;
        pan.x = el.clientWidth / 2 - centerX * zoom.value;
        pan.y = el.clientHeight / 2 - centerY * zoom.value;
    });
}

const canvasWrapper = useTemplateRef('canvasWrapper');
const isFullscreen = ref(false);

function toggleFullscreen() {
    if (document.fullscreenElement) {
        document.exitFullscreen();
    } else {
        canvasWrapper.value?.requestFullscreen();
    }
}

function onFullscreenChange() {
    isFullscreen.value = document.fullscreenElement === canvasWrapper.value;
    updateCanvasHeight();
}

onMounted(() =>
    document.addEventListener('fullscreenchange', onFullscreenChange),
);
onBeforeUnmount(() =>
    document.removeEventListener('fullscreenchange', onFullscreenChange),
);

const canvasHeight = ref(600);

function updateCanvasHeight() {
    const el = canvasWrapper.value;

    if (!el || isFullscreen.value) {
        return;
    }

    const top = el.getBoundingClientRect().top;
    canvasHeight.value = Math.max(320, window.innerHeight - top - 16);
}

onMounted(() => {
    nextTick(updateCanvasHeight);
    window.addEventListener('resize', updateCanvasHeight);
});
onBeforeUnmount(() => window.removeEventListener('resize', updateCanvasHeight));
watch(
    () => props.olts,
    () => nextTick(updateCanvasHeight),
);
const { can } = usePermissions();
</script>

<template>
    <Head title="Topologi" />

    <div class="flex flex-col gap-6 p-4">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-lg font-semibold">Topologi</h1>
                <p class="text-sm text-muted-foreground">
                    Diagram jaringan OLT → ODC → ODP → Client. Klik sebuah node
                    lalu pilih "Tambah ODC/ODP di bawahnya" untuk menambah jalur
                    (atau klik-kanan). Geser node untuk atur posisi.
                </p>
            </div>
            <Button
                v-if="can('network.create')"
                @click="openCreateForm('olt', null)"
            >
                <Plus class="size-4" />
                Tambah OLT
            </Button>
        </div>

        <div
            class="flex flex-wrap items-center gap-4 text-xs text-muted-foreground"
        >
            <template v-for="item in nodeTypes" :key="item.type">
                <label
                    v-if="can('network.update')"
                    class="relative inline-flex cursor-pointer items-center gap-1.5"
                    :title="`Ganti warna ${item.label}`"
                >
                    <span
                        class="inline-block size-3 rounded-full ring-1 ring-border"
                        :style="nodeDotStyle(item.type)"
                    ></span>
                    {{ item.label }}
                    <input
                        type="color"
                        class="absolute inset-0 size-full cursor-pointer opacity-0"
                        :value="typeColors[item.type]"
                        @change="
                            saveTypeColor(
                                item.type,
                                ($event.target as HTMLInputElement).value,
                            )
                        "
                    />
                </label>
                <span v-else class="inline-flex items-center gap-1.5">
                    <span
                        class="inline-block size-3 rounded-full"
                        :style="nodeDotStyle(item.type)"
                    ></span>
                    {{ item.label }}
                </span>
            </template>
            <span v-if="typeColorError" class="text-destructive">{{
                typeColorError
            }}</span>
            <span class="h-3 w-px bg-border" />
            <span class="inline-flex items-center gap-1.5">
                <span class="inline-block h-0.5 w-4 bg-green-600"></span>
                Baik (≥ {{ thresholds.goodMinDbm }} dBm)
            </span>
            <span class="inline-flex items-center gap-1.5">
                <span class="inline-block h-0.5 w-4 bg-amber-500"></span>
                Waspada ({{ thresholds.goodMinDbm }} s/d
                {{ thresholds.warningMinDbm }} dBm)
            </span>
            <span class="inline-flex items-center gap-1.5">
                <span class="inline-block h-0.5 w-4 bg-red-600"></span>
                Buruk (&lt; {{ thresholds.warningMinDbm }} atau &gt;
                {{ thresholds.overloadMaxDbm }} dBm)
            </span>
            <span
                >Geser node untuk atur posisi. Klik untuk detail. Klik-kanan
                buat tambah/edit/hapus.</span
            >
        </div>

        <div
            v-if="olts.length > 0"
            class="flex flex-wrap items-center gap-2 text-xs"
        >
            <span class="text-muted-foreground">Status redaman:</span>
            <span
                v-if="problemNodes.length === 0 && warningNodes.length === 0"
                class="rounded-md border px-2 py-1"
                :class="statusStyle.good.badge"
            >
                Semua node dalam batas aman
            </span>
            <button
                v-if="problemNodes.length > 0"
                type="button"
                class="inline-flex items-center gap-1.5 rounded-md border px-2 py-1 hover:opacity-80"
                :class="statusStyle.low.badge"
                title="Klik untuk menyorot; klik lagi untuk node berikutnya"
                @click="highlightGroup('problem')"
            >
                <AlertTriangle class="size-3.5" />
                {{ countByKind(problemNodes) }} buruk
                <span
                    v-if="highlightCursor.group === 'problem'"
                    class="opacity-70"
                    >({{ highlightCursor.index + 1 }}/{{
                        problemNodes.length
                    }})</span
                >
            </button>
            <button
                v-if="warningNodes.length > 0"
                type="button"
                class="inline-flex items-center gap-1.5 rounded-md border px-2 py-1 hover:opacity-80"
                :class="statusStyle.warning.badge"
                title="Klik untuk menyorot; klik lagi untuk node berikutnya"
                @click="highlightGroup('warning')"
            >
                {{ countByKind(warningNodes) }} waspada
                <span
                    v-if="highlightCursor.group === 'warning'"
                    class="opacity-70"
                    >({{ highlightCursor.index + 1 }}/{{
                        warningNodes.length
                    }})</span
                >
            </button>
        </div>

        <div
            v-if="olts.length === 0"
            class="rounded-lg border border-dashed border-sidebar-border/70 p-8 text-center text-sm text-muted-foreground dark:border-sidebar-border"
        >
            Belum ada OLT untuk digambar.
        </div>

        <div
            v-else
            ref="canvasWrapper"
            class="relative rounded-lg border border-sidebar-border/70 bg-background dark:border-sidebar-border"
            :class="isFullscreen ? 'h-screen' : ''"
            :style="isFullscreen ? {} : { height: `${canvasHeight}px` }"
        >
            <div
                class="absolute top-3 left-3 z-10 w-64 max-w-[calc(100%-13rem)]"
            >
                <div class="relative">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground"
                    />
                    <Input
                        v-model="searchQuery"
                        type="search"
                        placeholder="Cari node (nama/kode)"
                        class="h-8 bg-background pl-8 text-sm"
                        @focus="isSearchFocused = true"
                        @blur="isSearchFocused = false"
                        @keydown.enter.prevent="onSearchEnter"
                        @keydown.esc="searchQuery = ''"
                    />
                </div>
                <div
                    v-if="isSearchFocused && searchQuery.trim() !== ''"
                    class="mt-1 overflow-hidden rounded-md border border-sidebar-border/70 bg-popover text-sm shadow-md dark:border-sidebar-border"
                >
                    <p
                        v-if="searchResults.length === 0"
                        class="px-3 py-2 text-xs text-muted-foreground"
                    >
                        Tidak ada node yang cocok.
                    </p>
                    <button
                        v-for="node in searchResults"
                        :key="node.key"
                        type="button"
                        class="flex w-full items-center gap-2 px-3 py-1.5 text-left hover:bg-muted"
                        @mousedown.prevent="selectSearchResult(node)"
                    >
                        <span
                            class="inline-block size-2 shrink-0 rounded-full"
                            :style="nodeDotStyle(node.type)"
                        />
                        <span class="truncate">{{ node.label }}</span>
                        <span
                            class="ml-auto shrink-0 text-xs text-muted-foreground"
                            >{{ node.sublabel }}</span
                        >
                    </button>
                </div>
            </div>

            <div class="absolute top-3 right-3 z-10 flex gap-1">
                <div
                    class="mr-1 inline-flex rounded-md bg-secondary p-0.5"
                    role="group"
                    aria-label="Mode tampilan"
                >
                    <button
                        type="button"
                        class="inline-flex h-7 items-center gap-1.5 rounded px-2 text-xs font-medium"
                        :class="
                            viewMode === 'diagram'
                                ? 'bg-background shadow-sm'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        :aria-pressed="viewMode === 'diagram'"
                        @click="setViewMode('diagram')"
                    >
                        <Network class="size-3.5" />
                        Diagram
                    </button>
                    <button
                        type="button"
                        class="inline-flex h-7 items-center gap-1.5 rounded px-2 text-xs font-medium"
                        :class="
                            viewMode === 'map'
                                ? 'bg-background shadow-sm'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        :aria-pressed="viewMode === 'map'"
                        @click="setViewMode('map')"
                    >
                        <MapIcon class="size-3.5" />
                        Peta
                    </button>
                </div>
                <Button
                    v-if="viewMode === 'diagram' && can('network.update')"
                    variant="secondary"
                    size="icon-sm"
                    title="Undo geser posisi (Ctrl+Z)"
                    :disabled="undoStack.length === 0"
                    @click="undoMove"
                >
                    <Undo2 class="size-4" />
                </Button>
                <Button
                    v-if="viewMode === 'diagram' && can('network.update')"
                    variant="secondary"
                    size="icon-sm"
                    title="Rapikan layout"
                    @click="openResetLayout"
                >
                    <LayoutGrid class="size-4" />
                </Button>
                <Button
                    variant="secondary"
                    size="icon-sm"
                    title="Tampilkan semua (fit to screen)"
                    @click="fitToScreen"
                >
                    <Scan class="size-4" />
                </Button>
                <template v-if="viewMode === 'diagram'">
                    <Button
                        variant="secondary"
                        size="icon-sm"
                        :disabled="zoom <= MIN_ZOOM"
                        @click="zoomOut"
                    >
                        <ZoomOut class="size-4" />
                    </Button>
                    <Button
                        variant="secondary"
                        size="icon-sm"
                        :disabled="zoom >= MAX_ZOOM"
                        @click="zoomIn"
                    >
                        <ZoomIn class="size-4" />
                    </Button>
                </template>
                <Button
                    variant="secondary"
                    size="icon-sm"
                    @click="toggleFullscreen"
                >
                    <Minimize v-if="isFullscreen" class="size-4" />
                    <Maximize v-else class="size-4" />
                </Button>
            </div>

            <template v-if="viewMode === 'map'">
                <TopologyMap
                    ref="topologyMap"
                    class="rounded-lg"
                    :nodes="mapLayout.pinned"
                    :type-colors="typeColors"
                    :highlight-keys="highlightKeyList"
                    @select="openDetailByKey"
                />
                <div
                    v-if="mapLayout.unpinned > 0"
                    class="pointer-events-none absolute top-14 right-3 z-10 max-w-xs rounded-md border bg-background/90 px-2.5 py-1.5 text-xs text-muted-foreground shadow-sm"
                >
                    {{ mapLayout.unpinned }} node belum punya titik sendiri
                    (koordinatnya sama dengan induknya), jadi tidak tampil di
                    peta.
                </div>
            </template>

            <div
                v-else
                ref="viewport"
                class="diagram-grid relative h-full overflow-hidden"
                :class="
                    isPanning
                        ? 'cursor-grabbing'
                        : marquee
                          ? 'cursor-crosshair'
                          : 'cursor-grab'
                "
                :style="{
                    backgroundSize: `${GRID_SIZE * zoom}px ${GRID_SIZE * zoom}px`,
                    backgroundPosition: `${pan.x}px ${pan.y}px`,
                }"
                @contextmenu="openContextMenu($event, null)"
                @pointerdown="onCanvasPointerDown"
                @wheel="onWheel"
            >
                <div
                    class="absolute top-0 left-0"
                    :style="{
                        width: `${canvasSize.width}px`,
                        height: `${canvasSize.height}px`,
                        transform: `translate(${pan.x}px, ${pan.y}px) scale(${zoom})`,
                        transformOrigin: '0 0',
                    }"
                >
                    <div
                        v-if="marquee"
                        class="absolute border border-primary bg-primary/10"
                        :style="{
                            left: `${marquee.x}px`,
                            top: `${marquee.y}px`,
                            width: `${marquee.width}px`,
                            height: `${marquee.height}px`,
                        }"
                    />

                    <svg
                        class="absolute inset-0"
                        :width="canvasSize.width"
                        :height="canvasSize.height"
                    >
                        <line
                            v-for="edge in edges"
                            :key="`${edge.from.key}-${edge.to.key}`"
                            :x1="pos(edge.from, 'x')"
                            :y1="pos(edge.from, 'y') + 24"
                            :x2="pos(edge.to, 'x')"
                            :y2="pos(edge.to, 'y') - 24"
                            :stroke="statusStyle[edge.to.powerStatus].stroke"
                            :stroke-width="
                                edge.to.powerStatus === 'unknown' ? 1.5 : 2
                            "
                            :stroke-dasharray="
                                edge.to.powerStatus === 'unknown'
                                    ? '5,5'
                                    : undefined
                            "
                        />
                    </svg>

                    <button
                        v-for="node in allNodes"
                        :key="node.key"
                        type="button"
                        class="absolute flex w-36 -translate-x-1/2 -translate-y-1/2 flex-col items-center gap-0.5 rounded-lg border-2 px-2 py-1.5 text-center shadow-sm select-none active:cursor-grabbing"
                        :class="[
                            node.status !== 'active' ? 'opacity-60' : '',
                            selectedKeys.has(node.key)
                                ? 'ring-2 ring-primary ring-offset-2'
                                : '',
                        ]"
                        :style="{
                            ...nodeBoxStyle(node.type),
                            left: `${pos(node, 'x')}px`,
                            top: `${pos(node, 'y')}px`,
                            touchAction: 'none',
                        }"
                        @pointerdown="onNodePointerDown($event, node)"
                        @contextmenu.stop="openContextMenu($event, node)"
                    >
                        <span
                            class="flex items-center gap-1 text-xs font-medium"
                        >
                            <span
                                class="inline-block size-2 shrink-0 rounded-full"
                                :style="nodeDotStyle(node.type)"
                            />
                            <span class="truncate">{{ node.label }}</span>
                        </span>
                        <span class="text-[10px] text-muted-foreground">{{
                            node.sublabel
                        }}</span>
                        <Badge
                            v-if="node.badge"
                            variant="outline"
                            class="px-1.5 py-0 text-[10px]"
                        >
                            {{ node.badge }}
                        </Badge>
                        <Badge
                            v-if="node.powerDb !== null"
                            variant="outline"
                            class="px-1.5 py-0 text-[10px]"
                            :class="statusStyle[node.powerStatus].badge"
                            :title="statusStyle[node.powerStatus].label"
                        >
                            {{ node.powerDb }} dBm
                        </Badge>
                        <Badge
                            v-if="node.status !== 'active'"
                            variant="secondary"
                            class="px-1.5 py-0 text-[10px]"
                        >
                            Nonaktif
                        </Badge>
                    </button>
                </div>
            </div>
        </div>

        <Sheet v-model:open="isDetailOpen">
            <SheetContent side="right" class="overflow-y-auto">
                <SheetHeader>
                    <SheetTitle>{{ selected?.label }}</SheetTitle>
                </SheetHeader>

                <div
                    v-if="selected && !isClient(selected)"
                    class="flex flex-wrap gap-2 px-4"
                >
                    <Button
                        v-if="
                            can('network.create') &&
                            (selected.type === 'olt' || selected.type === 'odc')
                        "
                        type="button"
                        size="sm"
                        @click="addChildFromDetail('odc')"
                    >
                        <Plus class="size-3.5" />
                        Tambah ODC di bawahnya
                    </Button>
                    <Button
                        v-if="
                            can('network.create') &&
                            (selected.type === 'odc' || selected.type === 'odp')
                        "
                        type="button"
                        size="sm"
                        @click="addChildFromDetail('odp')"
                    >
                        <Plus class="size-3.5" />
                        Tambah ODP di bawahnya
                    </Button>
                    <Button
                        v-if="canAddJointBox(selected)"
                        type="button"
                        size="sm"
                        variant="outline"
                        @click="openCreateJointBox(selected)"
                    >
                        <Plus class="size-3.5" />
                        Pasang JB di kabel masuk
                    </Button>
                    <Button
                        v-if="can('network.update')"
                        type="button"
                        size="sm"
                        variant="outline"
                        @click="editFromDetail"
                    >
                        <Pencil class="size-3.5" />
                        Edit
                    </Button>
                    <Button
                        v-if="can('network.delete')"
                        type="button"
                        size="sm"
                        variant="outline"
                        class="text-destructive"
                        @click="destroyNode(selected)"
                    >
                        <Trash2 class="size-3.5" />
                        Hapus
                    </Button>
                </div>

                <div
                    v-if="
                        selected && isClient(selected) && can('clients.update')
                    "
                    class="flex flex-wrap gap-2 px-4"
                >
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        @click="openClientInDataPage(selected)"
                    >
                        <Pencil class="size-3.5" />
                        Edit di Data Client
                    </Button>
                </div>

                <dl
                    v-if="selected"
                    class="grid grid-cols-3 gap-x-4 gap-y-2 px-4 pb-4 text-sm"
                >
                    <template v-if="!isClient(selected)">
                        <dt class="text-muted-foreground">Kode</dt>
                        <dd class="col-span-2">{{ selected.sublabel }}</dd>
                    </template>

                    <dt class="text-muted-foreground">Status</dt>
                    <dd class="col-span-2">{{ selected.status }}</dd>

                    <template v-if="selected.type === 'jb'">
                        <dt class="text-muted-foreground">Kapasitas</dt>
                        <dd class="col-span-2">
                            {{ (selected.detail as JointBoxEntry).core_count }}
                            core
                        </dd>

                        <dt class="text-muted-foreground">Warna kabel</dt>
                        <dd class="col-span-2">
                            <span
                                v-if="
                                    (selected.detail as JointBoxEntry)
                                        .cable_color
                                "
                                class="inline-flex items-center gap-1.5"
                            >
                                <span
                                    class="inline-block size-3 rounded-full ring-1 ring-border"
                                    :style="
                                        fiberSwatch(
                                            (selected.detail as JointBoxEntry)
                                                .cable_color,
                                        )
                                    "
                                ></span>
                                {{
                                    fiberLabel(
                                        (selected.detail as JointBoxEntry)
                                            .cable_color,
                                    )
                                }}
                            </span>
                            <span v-else>-</span>
                        </dd>

                        <dt class="text-muted-foreground">Warna core</dt>
                        <dd class="col-span-2 flex flex-wrap gap-1.5">
                            <span
                                v-for="color in (
                                    selected.detail as JointBoxEntry
                                ).core_colors ?? []"
                                :key="color"
                                class="inline-flex items-center gap-1.5 rounded-full border px-2 py-0.5 text-xs"
                            >
                                <span
                                    class="inline-block size-3 rounded-full ring-1 ring-border"
                                    :style="fiberSwatch(color)"
                                ></span>
                                {{ fiberLabel(color) }}
                            </span>
                            <span
                                v-if="
                                    !(selected.detail as JointBoxEntry)
                                        .core_colors?.length
                                "
                                >-</span
                            >
                        </dd>

                        <template
                            v-if="
                                (selected.detail as JointBoxEntry).latitude !==
                                null
                            "
                        >
                            <dt class="text-muted-foreground">Koordinat</dt>
                            <dd class="col-span-2">
                                {{
                                    (selected.detail as JointBoxEntry).latitude
                                }},
                                {{
                                    (selected.detail as JointBoxEntry).longitude
                                }}
                            </dd>
                        </template>
                    </template>

                    <template v-if="isOdc(selected) || isOdp(selected)">
                        <dt class="text-muted-foreground">Alamat</dt>
                        <dd class="col-span-2 whitespace-pre-line">
                            {{
                                (selected.detail as OdcNode | OdpNode)
                                    .address || '-'
                            }}
                        </dd>
                    </template>

                    <template v-if="!isClient(selected)">
                        <dt class="text-muted-foreground">Catatan Teknis</dt>
                        <dd class="col-span-2 whitespace-pre-line">
                            {{
                                (selected.detail as OltNode | OdcNode | OdpNode)
                                    .notes ?? '-'
                            }}
                        </dd>

                        <dt class="text-muted-foreground">Terakhir Diedit</dt>
                        <dd class="col-span-2 text-xs text-muted-foreground">
                            {{
                                (selected.detail as OltNode | OdcNode | OdpNode)
                                    .updated_by?.name ?? 'Tidak diketahui'
                            }}
                            ·
                            {{
                                new Date(
                                    (
                                        selected.detail as
                                            OltNode | OdcNode | OdpNode
                                    ).updated_at,
                                ).toLocaleString('id-ID')
                            }}
                        </dd>
                    </template>

                    <template v-if="isClient(selected)">
                        <dt class="text-muted-foreground">ID Client</dt>
                        <dd class="col-span-2">{{ selected.id }}</dd>

                        <dt class="text-muted-foreground">Paket</dt>
                        <dd class="col-span-2">
                            {{
                                (selected.detail as ClientLeaf).package?.name ??
                                '-'
                            }}
                        </dd>

                        <dt class="text-muted-foreground">IP Router</dt>
                        <dd class="col-span-2">
                            {{
                                (selected.detail as ClientLeaf).router_ip ?? '-'
                            }}
                        </dd>

                        <dt class="text-muted-foreground">SN Modem</dt>
                        <dd class="col-span-2">
                            {{
                                (selected.detail as ClientLeaf).modem_sn ?? '-'
                            }}
                        </dd>

                        <dt class="text-muted-foreground">Kelola Data</dt>
                        <dd class="col-span-2 text-xs text-muted-foreground">
                            Detail lengkap (alamat, paket, invoice, dsb.) ada di
                            halaman Data Client.
                        </dd>
                    </template>

                    <template v-if="isOdc(selected)">
                        <dt class="text-muted-foreground">Splitter</dt>
                        <dd class="col-span-2">
                            <SplitterChainView
                                :node="selected.detail as OdcNode"
                                :output-role-class="outputRoleClass"
                            />
                        </dd>
                        <dt class="text-muted-foreground">Disambung dari</dt>
                        <dd class="col-span-2">
                            {{ feederDescription(selected.detail as OdcNode) }}
                        </dd>
                        <dt class="text-muted-foreground">Power Masuk (dBm)</dt>
                        <dd class="col-span-2">
                            {{ (selected.detail as OdcNode).input_db ?? '-' }}
                        </dd>
                        <dt class="text-muted-foreground">
                            Power Keluar (dBm)
                        </dt>
                        <dd
                            class="col-span-2 font-medium"
                            :class="statusStyle[selected.powerStatus].text"
                        >
                            {{ (selected.detail as OdcNode).output_db ?? '-' }}
                            <span
                                v-if="selected.powerStatus !== 'unknown'"
                                class="text-xs font-normal"
                                >·
                                {{
                                    statusStyle[selected.powerStatus].label
                                }}</span
                            >
                        </dd>
                        <dt class="text-muted-foreground">
                            Power ke ODP berikutnya (dBm)
                        </dt>
                        <dd class="col-span-2">
                            {{ (selected.detail as OdcNode).next_db ?? '-' }}
                        </dd>
                    </template>

                    <template v-if="isClient(selected)">
                        <dt class="text-muted-foreground">Daya di ONT</dt>
                        <dd class="col-span-2">
                            <template v-if="selectedClientPower">
                                <span
                                    class="font-medium"
                                    :class="
                                        statusStyle[selected.powerStatus].text
                                    "
                                    >{{
                                        selectedClientPower.port
                                            .final_power_db ?? '-'
                                    }}
                                    dBm</span
                                >
                                <span class="text-xs text-muted-foreground">
                                    (dihitung otomatis,
                                    {{ selectedClientPower.odp.name }} port
                                    {{ selectedClientPower.port.port_number }})
                                </span>
                                <dl
                                    class="mt-1.5 grid grid-cols-[1fr_auto] gap-x-3 gap-y-0.5 rounded-md bg-muted/50 px-2 py-1.5 text-xs"
                                >
                                    <template
                                        v-if="selectedClientPower.splitter"
                                    >
                                        <dt class="text-muted-foreground">
                                            Masuk splitter
                                            {{
                                                selectedClientPower.splitter.key
                                            }}
                                            ({{
                                                selectedClientPower.splitter
                                                    .ratio
                                            }})
                                        </dt>
                                        <dd class="text-right tabular-nums">
                                            {{
                                                selectedClientPower.splitter
                                                    .input ?? '-'
                                            }}
                                            dBm
                                        </dd>
                                    </template>
                                    <dt class="text-muted-foreground">
                                        {{
                                            selectedClientPower.outputName
                                                ? 'Keluar output ' +
                                                  selectedClientPower.outputName
                                                : 'Output ODP'
                                        }}
                                    </dt>
                                    <dd class="text-right tabular-nums">
                                        {{
                                            selectedClientPower.baseDb ?? '-'
                                        }}
                                        dBm
                                    </dd>
                                    <dt class="text-muted-foreground">
                                        Kabel drop
                                        {{ selectedClientPower.cableM ?? 0 }} m
                                    </dt>
                                    <dd class="text-right tabular-nums">
                                        -{{
                                            selectedClientPower.cableLossDb
                                        }}
                                        dB
                                    </dd>
                                    <dt class="text-muted-foreground">
                                        Konektor/sambungan client
                                    </dt>
                                    <dd class="text-right tabular-nums">
                                        -{{
                                            selectedClientPower.jointLossDb
                                        }}
                                        dB
                                    </dd>
                                    <dt class="border-t pt-0.5 font-medium">
                                        Daya di client
                                    </dt>
                                    <dd
                                        class="border-t pt-0.5 text-right font-medium tabular-nums"
                                    >
                                        {{
                                            selectedClientPower.finalDb ?? '-'
                                        }}
                                        dBm
                                    </dd>
                                </dl>
                                <span
                                    v-if="
                                        selectedClientPower.port.measurements
                                            .length > 0
                                    "
                                    class="mt-1 block text-xs text-muted-foreground"
                                >
                                    Ukur terakhir:
                                    {{
                                        selectedClientPower.port.measurements[0]
                                            .power_dbm
                                    }}
                                    dBm, detail di panel ODP.
                                </span>
                            </template>
                            <span v-else class="text-xs text-muted-foreground"
                                >Belum tercatat di port ODP mana pun.</span
                            >
                        </dd>
                    </template>

                    <template v-if="isOdp(selected)">
                        <dt class="text-muted-foreground">Splitter</dt>
                        <dd class="col-span-2">
                            <SplitterChainView
                                :node="selected.detail as OdpNode"
                                :output-role-class="outputRoleClass"
                            />
                        </dd>
                        <dt class="text-muted-foreground">Disambung dari</dt>
                        <dd class="col-span-2">
                            {{ feederDescription(selected.detail as OdpNode) }}
                        </dd>
                        <dt class="text-muted-foreground">Power Masuk (dBm)</dt>
                        <dd class="col-span-2">
                            {{ (selected.detail as OdpNode).input_db ?? '-' }}
                        </dd>
                        <dt class="text-muted-foreground">
                            Power Keluar (dBm)
                        </dt>
                        <dd
                            class="col-span-2 font-medium"
                            :class="statusStyle[selected.powerStatus].text"
                        >
                            {{ (selected.detail as OdpNode).output_db ?? '-' }}
                            <span
                                v-if="selected.powerStatus !== 'unknown'"
                                class="text-xs font-normal"
                                >·
                                {{
                                    statusStyle[selected.powerStatus].label
                                }}</span
                            >
                        </dd>
                        <dt class="text-muted-foreground">
                            Power ke ODP berikutnya (dBm)
                        </dt>
                        <dd class="col-span-2">
                            {{ (selected.detail as OdpNode).next_db ?? '-' }}
                        </dd>
                        <dt class="text-muted-foreground">Client</dt>
                        <dd class="col-span-2">
                            <p
                                v-if="
                                    (selected.detail as OdpNode).clients
                                        .length === 0
                                "
                                class="text-xs text-muted-foreground"
                            >
                                Belum ada client.
                            </p>
                            <ul v-else class="space-y-0.5 text-xs">
                                <li
                                    v-for="client in (
                                        selected.detail as OdpNode
                                    ).clients"
                                    :key="client.id"
                                >
                                    {{ client.name }}
                                    <span class="text-muted-foreground">
                                        ({{ client.id }})
                                    </span>
                                </li>
                            </ul>
                        </dd>
                    </template>
                </dl>

                <section
                    v-if="selected && (isOdc(selected) || isOdp(selected))"
                    class="flex flex-col gap-3 border-t px-4 py-4"
                >
                    <h3 class="flex items-center gap-1.5 text-sm font-medium">
                        <MapPin class="size-4" />
                        Lokasi Box
                    </h3>

                    <template v-if="hasOwnLocation(selected)">
                        <MarkersMap
                            :key="selected.key"
                            height="200px"
                            :markers="[
                                {
                                    id: selected.key,
                                    latitude: (
                                        selected.detail as OdcNode | OdpNode
                                    ).latitude,
                                    longitude: (
                                        selected.detail as OdcNode | OdpNode
                                    ).longitude,
                                    title: selected.label,
                                    description: selected.sublabel,
                                },
                            ]"
                        />
                        <LocationActions
                            :latitude="
                                (selected.detail as OdcNode | OdpNode).latitude
                            "
                            :longitude="
                                (selected.detail as OdcNode | OdpNode).longitude
                            "
                        />
                    </template>
                    <p v-else class="text-xs text-muted-foreground">
                        Titik lokasi belum dipin.
                        <template v-if="can('network.update')">
                            Klik <strong>Edit</strong> untuk menandai di peta.
                        </template>
                    </p>

                    <a
                        v-if="(selected.detail as OdcNode | OdpNode).foto_link"
                        :href="
                            (selected.detail as OdcNode | OdpNode).foto_link!
                        "
                        target="_blank"
                        rel="noopener noreferrer"
                        class="inline-flex items-center gap-1.5 self-start rounded-md border px-3 py-1.5 text-xs hover:bg-muted"
                    >
                        <ImageIcon class="size-3.5" />
                        Lihat foto lokasi
                        <ExternalLink class="size-3" />
                    </a>
                    <p v-else class="text-xs text-muted-foreground">
                        Belum ada foto lokasi.
                    </p>
                </section>

                <div
                    v-if="selected && (isOdc(selected) || isOdp(selected))"
                    class="border-t border-sidebar-border/70 px-4 pt-4 pb-4 dark:border-sidebar-border"
                >
                    <MeasurementPanel
                        :measurements="
                            (selected.detail as OdcNode | OdpNode).measurements
                        "
                        :simulated-db="
                            (selected.detail as OdcNode | OdpNode).output_db
                        "
                        simulated-label="Power Keluar"
                        :config="ponConfig"
                        :can-record="can('network.update')"
                        :can-delete="can('network.delete')"
                        @record="recordBoxMeasurement(selected!)"
                        @changed="reloadTopology"
                    />
                </div>

                <div
                    v-if="selected && isOdp(selected)"
                    class="flex items-center justify-between gap-2 border-t border-sidebar-border/70 px-4 pt-4 dark:border-sidebar-border"
                >
                    <p class="text-xs text-muted-foreground">
                        Perkirakan daya kalau client baru dipasang di port
                        kosong ODP ini.
                    </p>
                    <Button
                        type="button"
                        size="sm"
                        variant="secondary"
                        @click="openSimulation(selected!)"
                    >
                        Simulasi pasang client
                    </Button>
                </div>

                <div
                    v-if="selected && isOdp(selected)"
                    class="flex flex-col gap-3 border-t border-sidebar-border/70 px-4 pt-4 pb-4 dark:border-sidebar-border"
                >
                    <div class="flex items-center justify-between">
                        <h3 class="text-sm font-medium">Sambungan Client</h3>
                        <Button
                            v-if="can('network.create')"
                            type="button"
                            size="sm"
                            variant="secondary"
                            @click="openCreatePortForm(selected!)"
                        >
                            <Plus class="size-3.5" />
                            Tambah
                        </Button>
                    </div>

                    <p
                        v-if="(selected.detail as OdpNode).ports.length === 0"
                        class="text-xs text-muted-foreground"
                    >
                        Belum ada sambungan client tercatat.
                    </p>

                    <div
                        v-for="port in (selected.detail as OdpNode).ports"
                        :key="port.id"
                        class="rounded-md border border-sidebar-border/70 p-3 text-xs dark:border-sidebar-border"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <p class="text-sm font-medium">
                                    Port {{ port.port_number }}
                                    <span
                                        v-if="
                                            portOutput(
                                                selected.detail as OdpNode,
                                                port.port_number,
                                            )
                                        "
                                        class="text-xs font-normal text-muted-foreground"
                                        >({{
                                            portOutput(
                                                selected.detail as OdpNode,
                                                port.port_number,
                                            )
                                        }})</span
                                    >
                                    —
                                    {{ port.label ?? 'Belum ada nama' }}
                                </p>
                                <p
                                    v-if="port.client_address"
                                    class="text-muted-foreground"
                                >
                                    {{ port.client_address }}
                                </p>
                            </div>
                            <div class="flex shrink-0 items-center gap-1">
                                <Button
                                    v-if="can('network.update')"
                                    type="button"
                                    variant="ghost"
                                    size="icon-sm"
                                    @click="openEditPortForm(selected!, port)"
                                >
                                    <Pencil class="size-3.5" />
                                </Button>
                                <Button
                                    v-if="can('network.delete')"
                                    type="button"
                                    variant="ghost"
                                    size="icon-sm"
                                    @click="destroyPort(selected!, port)"
                                >
                                    <Trash2 class="size-3.5" />
                                </Button>
                            </div>
                        </div>

                        <dl class="mt-2 grid grid-cols-2 gap-x-3 gap-y-1">
                            <dt class="text-muted-foreground">Kabel dibawa</dt>
                            <dd>{{ port.cable_brought_m ?? '-' }} m</dd>
                            <dt class="text-muted-foreground">Kabel sisa</dt>
                            <dd>{{ port.cable_remaining_m ?? '-' }} m</dd>
                            <dt class="text-muted-foreground">
                                Kabel terpakai
                            </dt>
                            <dd>{{ port.cable_used_m ?? '-' }} m</dd>
                            <dt class="text-muted-foreground">Redaman kabel</dt>
                            <dd>{{ port.cable_loss_db ?? '-' }} dB</dd>
                            <dt class="text-muted-foreground">
                                Daya di client
                            </dt>
                            <dd
                                class="font-medium"
                                :class="
                                    statusStyle[
                                        powerStatus(
                                            port.final_power_db,
                                            ponConfig,
                                        )
                                    ].text
                                "
                            >
                                {{ port.final_power_db ?? '-' }} dBm
                            </dd>
                        </dl>

                        <p
                            v-if="port.splice_notes"
                            class="mt-2 whitespace-pre-line text-muted-foreground"
                        >
                            Catatan sambungan: {{ port.splice_notes }}
                        </p>

                        <div
                            class="mt-2 border-t border-sidebar-border/70 pt-2 dark:border-sidebar-border"
                        >
                            <MeasurementPanel
                                :measurements="port.measurements"
                                :simulated-db="port.final_power_db"
                                simulated-label="Daya di client"
                                :config="ponConfig"
                                :can-record="can('network.update')"
                                :can-delete="can('network.delete')"
                                @record="
                                    recordPortMeasurement(
                                        selected!.detail as OdpNode,
                                        port,
                                    )
                                "
                                @changed="reloadTopology"
                            />
                        </div>

                        <div class="mt-2 flex items-center gap-3">
                            <span
                                v-if="
                                    port.latitude !== null &&
                                    port.longitude !== null
                                "
                                class="text-muted-foreground"
                            >
                                {{ port.latitude }}, {{ port.longitude }}
                            </span>
                            <a
                                v-if="port.foto_link"
                                :href="port.foto_link"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex items-center gap-1 text-muted-foreground hover:underline"
                            >
                                <ExternalLink class="size-3" />
                                Lihat foto
                            </a>
                        </div>
                    </div>
                </div>
            </SheetContent>
        </Sheet>

        <div
            v-if="contextMenu"
            class="fixed z-50 min-w-44 rounded-md border border-sidebar-border/70 bg-popover py-1 text-sm shadow-md dark:border-sidebar-border"
            :style="{ left: `${contextMenu.x}px`, top: `${contextMenu.y}px` }"
            @click.stop
            @contextmenu.prevent
        >
            <template v-if="!contextMenu.node">
                <button
                    v-if="can('network.create')"
                    type="button"
                    class="flex w-full items-center gap-2 px-3 py-1.5 text-left hover:bg-muted"
                    @click="openCreateForm('olt', null)"
                >
                    <Plus class="size-3.5" /> Tambah OLT
                </button>
            </template>
            <template v-else-if="contextMenu.node.type === 'client'">
                <button
                    v-if="can('clients.update')"
                    type="button"
                    class="flex w-full items-center gap-2 px-3 py-1.5 text-left hover:bg-muted"
                    @click="openClientInDataPage(contextMenu.node)"
                >
                    <Pencil class="size-3.5" /> Edit di Data Client
                </button>
                <div v-else class="px-3 py-2 text-xs text-muted-foreground">
                    Client dikelola dari halaman Data Client.
                </div>
            </template>
            <template v-else>
                <button
                    v-if="
                        can('network.create') &&
                        (contextMenu.node.type === 'olt' ||
                            contextMenu.node.type === 'odc')
                    "
                    type="button"
                    class="flex w-full items-center gap-2 px-3 py-1.5 text-left hover:bg-muted"
                    @click="openCreateForm('odc', contextMenu.node)"
                >
                    <Plus class="size-3.5" /> Tambah ODC
                </button>
                <button
                    v-if="
                        can('network.create') &&
                        (contextMenu.node.type === 'odc' ||
                            contextMenu.node.type === 'odp')
                    "
                    type="button"
                    class="flex w-full items-center gap-2 px-3 py-1.5 text-left hover:bg-muted"
                    @click="openCreateForm('odp', contextMenu.node)"
                >
                    <Plus class="size-3.5" /> Tambah ODP
                </button>
                <button
                    v-if="canAddJointBox(contextMenu.node)"
                    type="button"
                    class="flex w-full items-center gap-2 px-3 py-1.5 text-left hover:bg-muted"
                    @click="openCreateJointBox(contextMenu.node)"
                >
                    <Plus class="size-3.5" /> Pasang JB di kabel masuk
                </button>
                <div
                    class="my-1 border-t border-sidebar-border/70 dark:border-sidebar-border"
                />
                <button
                    v-if="can('network.update')"
                    type="button"
                    class="flex w-full items-center gap-2 px-3 py-1.5 text-left hover:bg-muted"
                    @click="openEditForm(contextMenu.node)"
                >
                    <Pencil class="size-3.5" /> Edit
                </button>
                <button
                    v-if="can('network.delete')"
                    type="button"
                    class="flex w-full items-center gap-2 px-3 py-1.5 text-left text-destructive hover:bg-muted"
                    @click="destroyNode(contextMenu.node)"
                >
                    <Trash2 class="size-3.5" /> Hapus
                </button>
            </template>
        </div>

        <JointBoxFormDialog
            v-model:open="isJointBoxFormOpen"
            :odc="jointBoxTargetOdc"
            :joint-box="jointBoxEditing"
            :config="jointBoxConfig"
            :existing-joint-boxes="allJointBoxes"
            @saved="reloadTopology"
        />

        <MeasurementFormDialog
            v-model:open="isMeasurementFormOpen"
            :url="measurementTarget?.url ?? null"
            :title="measurementTarget?.title ?? ''"
            :simulated-db="measurementTarget?.simulatedDb ?? null"
            @saved="reloadTopology"
        />

        <ClientSimulationDialog
            v-model:open="isSimulationOpen"
            :odp="simulationOdp"
            :config="ponConfig"
        />

        <Dialog v-model:open="isDeleteOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>
                        Hapus {{ deleteTarget?.type.toUpperCase() }} "{{
                            deleteTarget?.label
                        }}"?
                    </DialogTitle>
                </DialogHeader>

                <div v-if="deleteImpact" class="space-y-3 text-sm">
                    <p
                        v-if="
                            deleteImpact.odc +
                                deleteImpact.odp +
                                deleteImpact.client >
                            0
                        "
                    >
                        Di bawah node ini ada
                        <span class="font-medium"
                            >{{ deleteImpact.odc }} ODC,
                            {{ deleteImpact.odp }} ODP, dan
                            {{ deleteImpact.client }} client</span
                        >.
                    </p>
                    <p
                        v-else-if="deleteTarget?.type !== 'jb'"
                        class="text-muted-foreground"
                    >
                        Tidak ada ODC/ODP/client di bawah node ini.
                    </p>

                    <div
                        v-if="deleteImpact.blockedReason"
                        class="flex items-start gap-2 rounded-md border px-3 py-2 text-xs"
                        :class="statusStyle.low.badge"
                    >
                        <AlertTriangle class="mt-0.5 size-3.5 shrink-0" />
                        <span>{{ deleteImpact.blockedReason }}</span>
                    </div>
                    <ul
                        v-else-if="deleteImpact.consequences.length > 0"
                        class="list-disc space-y-1 pl-5 text-xs text-muted-foreground"
                    >
                        <li
                            v-for="consequence in deleteImpact.consequences"
                            :key="consequence"
                        >
                            {{ consequence }}
                        </li>
                    </ul>

                    <p v-if="deleteError" class="text-sm text-destructive">
                        {{ deleteError }}
                    </p>
                </div>

                <DialogFooter>
                    <DialogClose as-child>
                        <Button variant="secondary" type="button">Batal</Button>
                    </DialogClose>
                    <Button
                        type="button"
                        variant="destructive"
                        :disabled="
                            deleteProcessing || !!deleteImpact?.blockedReason
                        "
                        @click="confirmDelete"
                    >
                        <Spinner v-if="deleteProcessing" />
                        Hapus
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="isResetLayoutOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Rapikan layout?</DialogTitle>
                </DialogHeader>
                <p class="text-sm text-muted-foreground">
                    Semua posisi node yang sudah digeser akan dihapus dan
                    diagram kembali ke susunan otomatis. Langkah ini tidak bisa
                    di-undo.
                </p>
                <p v-if="resetLayoutError" class="text-sm text-destructive">
                    {{ resetLayoutError }}
                </p>
                <DialogFooter>
                    <DialogClose as-child>
                        <Button variant="secondary" type="button">Batal</Button>
                    </DialogClose>
                    <Button
                        type="button"
                        :disabled="resetLayoutProcessing"
                        @click="confirmResetLayout"
                    >
                        <Spinner v-if="resetLayoutProcessing" />
                        Rapikan
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="isFormOpen">
            <DialogContent
                :class="['max-h-[90vh] overflow-y-auto', 'sm:max-w-4xl']"
            >
                <DialogHeader>
                    <DialogTitle>
                        {{ formMode === 'create' ? 'Tambah' : 'Edit' }}
                        {{ formType.toUpperCase() }}
                    </DialogTitle>
                </DialogHeader>

                <form class="space-y-4" @submit.prevent="submitForm">
                    <div class="grid gap-x-6 gap-y-4 md:grid-cols-2">
                        <div class="space-y-4">
                            <div class="grid grid-cols-2 gap-4">
                                <div class="grid gap-2">
                                    <Label for="f-code">Kode</Label>
                                    <Input
                                        id="f-code"
                                        v-model="fCode"
                                        required
                                    />
                                </div>
                                <div class="grid gap-2">
                                    <Label for="f-name">Nama</Label>
                                    <Input
                                        id="f-name"
                                        v-model="fName"
                                        required
                                    />
                                </div>
                            </div>

                            <div
                                v-if="formType === 'odc' && !isCascadedOdcForm"
                                class="grid gap-2"
                            >
                                <Label for="f-pon">Pon Port</Label>
                                <Select v-model="fPonPort">
                                    <SelectTrigger id="f-pon">
                                        <SelectValue
                                            placeholder="Tidak terhubung"
                                        />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem
                                            v-for="option in ponPortOptions"
                                            :key="option.value"
                                            :value="option.value"
                                        >
                                            {{ option.label }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>

                            <div
                                v-if="formType !== 'olt' && formFeederNode"
                                class="grid grid-cols-2 gap-4"
                            >
                                <div class="grid min-w-0 gap-2">
                                    <Label for="f-feed">Disambung dari</Label>
                                    <Select v-model="fFeedOutput">
                                        <SelectTrigger
                                            id="f-feed"
                                            class="w-full min-w-0"
                                        >
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem :value="AUTO_FEED">
                                                Otomatis
                                            </SelectItem>
                                            <SelectItem
                                                v-for="option in feedOutputOptions"
                                                :key="option.value"
                                                :value="option.value"
                                                :disabled="option.disabled"
                                            >
                                                {{ option.label }}
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                    <p class="text-xs text-muted-foreground">
                                        Induk: {{ formFeederNode.name
                                        }}<template
                                            v-if="fFeedOutput === AUTO_FEED"
                                        >
                                            · jalur lanjut dipilih
                                            otomatis</template
                                        >
                                    </p>
                                </div>
                                <div class="grid gap-2">
                                    <Label for="f-feeder-cable"
                                        >Kabel dari induk (m)</Label
                                    >
                                    <Input
                                        id="f-feeder-cable"
                                        v-model="fFeederCable"
                                        type="number"
                                        min="0"
                                        step="1"
                                        placeholder="Opsional"
                                    />
                                </div>
                            </div>

                            <div v-if="formType !== 'olt'" class="grid gap-2">
                                <div class="grid grid-cols-2 gap-4">
                                    <div class="grid gap-2">
                                        <Label for="f-connector-count"
                                            >Jumlah konektor</Label
                                        >
                                        <Input
                                            id="f-connector-count"
                                            v-model="fConnectorCount"
                                            type="number"
                                            min="0"
                                            max="20"
                                            step="1"
                                            :placeholder="`Default ${ponConfig.boxConnectorCount}`"
                                        />
                                    </div>
                                    <div class="grid gap-2">
                                        <Label for="f-splice-count"
                                            >Jumlah splice</Label
                                        >
                                        <Input
                                            id="f-splice-count"
                                            v-model="fSpliceCount"
                                            type="number"
                                            min="0"
                                            max="20"
                                            step="1"
                                            :placeholder="`Default ${ponConfig.boxSpliceCount}`"
                                        />
                                    </div>
                                </div>
                                <p class="text-xs text-muted-foreground">
                                    Rugi masuk box: kabel
                                    {{ formEntryLoss.cable }} dB +
                                    konektor/splice
                                    {{ formEntryLoss.joints }} dB ({{
                                        ponConfig.connectorLossDb
                                    }}
                                    dB/konektor, {{ ponConfig.spliceLossDb }}
                                    dB/splice).
                                </p>
                            </div>

                            <div class="grid gap-2">
                                <Label for="f-address">Alamat</Label>
                                <Input
                                    id="f-address"
                                    v-model="fAddress"
                                    placeholder="Mis. depan Masjid Al-Ikhlas, tiang ke-3"
                                />
                            </div>

                            <LocationField
                                v-if="formType === 'olt'"
                                v-model:latitude="fLatitude"
                                v-model:longitude="fLongitude"
                            />

                            <template v-if="formType !== 'olt'">
                                <LocationField
                                    v-model:latitude="fLatitude"
                                    v-model:longitude="fLongitude"
                                />
                                <p
                                    v-if="fLatitude === null"
                                    class="-mt-1 text-xs text-muted-foreground"
                                >
                                    Belum dipin: sementara ikut titik induknya.
                                    Klik peta atau tempel link Google Maps untuk
                                    menandai lokasi box.
                                </p>

                                <div class="grid gap-2">
                                    <Label for="f-photo">Foto Lokasi</Label>
                                    <img
                                        v-if="fPhotoPreview"
                                        :src="fPhotoPreview"
                                        alt="Pratinjau foto lokasi"
                                        class="max-h-48 w-full rounded-md border object-cover"
                                    />
                                    <input
                                        id="f-photo"
                                        type="file"
                                        accept="image/*"
                                        capture="environment"
                                        class="text-sm"
                                        @change="onNodePhotoChange"
                                    />
                                    <div
                                        v-if="fExistingPhoto && !fPhoto"
                                        class="flex flex-wrap items-center gap-3 text-xs"
                                    >
                                        <a
                                            v-if="!fRemovePhoto"
                                            :href="fExistingPhoto"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="inline-flex items-center gap-1 text-muted-foreground hover:underline"
                                        >
                                            <ExternalLink class="size-3" />
                                            Lihat foto saat ini
                                        </a>
                                        <button
                                            type="button"
                                            class="text-destructive hover:underline"
                                            @click="
                                                fRemovePhoto = !fRemovePhoto
                                            "
                                        >
                                            {{
                                                fRemovePhoto
                                                    ? 'Batal hapus foto'
                                                    : 'Hapus foto'
                                            }}
                                        </button>
                                    </div>
                                    <p class="text-xs text-muted-foreground">
                                        Foto box beserta sekitarnya (tiang,
                                        rumah, patokan) supaya teknisi mudah
                                        menemukannya. Maks 5 MB.
                                    </p>
                                </div>
                            </template>

                            <div class="grid gap-2">
                                <Label for="f-notes">Catatan Teknis</Label>
                                <textarea
                                    id="f-notes"
                                    v-model="fNotes"
                                    rows="3"
                                    class="flex w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm"
                                ></textarea>
                            </div>

                            <div class="grid gap-2">
                                <Label>Status</Label>
                                <Select v-model="fStatus">
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="active"
                                            >Aktif</SelectItem
                                        >
                                        <SelectItem value="inactive"
                                            >Nonaktif</SelectItem
                                        >
                                    </SelectContent>
                                </Select>
                            </div>
                        </div>
                        <div class="space-y-4">
                            <OltPonPortsField
                                v-if="formType === 'olt'"
                                v-model="fPonRows"
                            />

                            <div v-if="formType !== 'olt'" class="grid gap-2">
                                <div class="flex items-center justify-between">
                                    <Label>Susunan Splitter</Label>
                                    <div class="flex items-center gap-2">
                                        <div
                                            class="inline-flex rounded-md border border-sidebar-border/70 p-0.5 text-xs dark:border-sidebar-border"
                                        >
                                            <button
                                                v-for="mode in [
                                                    {
                                                        value: 'simple',
                                                        label: 'Sederhana',
                                                    },
                                                    {
                                                        value: 'advanced',
                                                        label: 'Lanjutan',
                                                    },
                                                ] as const"
                                                :key="mode.value"
                                                type="button"
                                                class="rounded px-2 py-1"
                                                :class="
                                                    splitterMode === mode.value
                                                        ? 'bg-primary text-primary-foreground'
                                                        : 'text-muted-foreground hover:bg-muted'
                                                "
                                                @click="
                                                    splitterMode = mode.value
                                                "
                                            >
                                                {{ mode.label }}
                                            </button>
                                        </div>
                                        <Button
                                            v-if="splitterMode === 'advanced'"
                                            type="button"
                                            size="sm"
                                            variant="secondary"
                                            @click="addSplitter"
                                        >
                                            <Plus class="size-3.5" />
                                            Splitter
                                        </Button>
                                    </div>
                                </div>

                                <template v-if="splitterMode === 'simple'">
                                    <div class="grid grid-cols-2 gap-2">
                                        <button
                                            v-for="preset in splitterPresets"
                                            :key="preset.id"
                                            type="button"
                                            class="rounded-md border px-3 py-2 text-left text-sm transition-colors"
                                            :class="
                                                activePresetId === preset.id
                                                    ? 'border-primary bg-primary/10'
                                                    : 'border-sidebar-border/70 hover:bg-muted dark:border-sidebar-border'
                                            "
                                            @click="applyPreset(preset)"
                                        >
                                            <span class="block font-medium">{{
                                                preset.label
                                            }}</span>
                                            <span
                                                class="block text-xs text-muted-foreground"
                                                >{{ preset.description }}</span
                                            >
                                        </button>
                                    </div>
                                    <p
                                        v-if="fSplitters.length === 0"
                                        class="text-xs text-muted-foreground"
                                    >
                                        Pilih salah satu preset, atau buka mode
                                        Lanjutan untuk menyusun splitter
                                        sendiri.
                                    </p>
                                    <p
                                        v-else-if="!activePresetId"
                                        class="text-xs text-muted-foreground"
                                    >
                                        Susunan saat ini tidak sama dengan
                                        preset mana pun — ubah lewat mode
                                        Lanjutan.
                                    </p>
                                    <SplitterChainView
                                        v-if="fSplitters.length > 0"
                                        :node="{
                                            splitter_powers:
                                                formChain.splitters,
                                        }"
                                        :output-role-class="outputRoleClass"
                                    />
                                </template>

                                <template v-else>
                                    <p
                                        v-if="fSplitters.length === 0"
                                        class="text-xs text-muted-foreground"
                                    >
                                        Tanpa splitter — sinyal diteruskan apa
                                        adanya. Tambah splitter; splitter
                                        berikutnya bisa disambung ke salah satu
                                        output splitter sebelumnya (mis. 1:2 →
                                        1:4, atau 20:80 → 1:8).
                                    </p>
                                    <div
                                        v-for="(
                                            splitter, splitterIndex
                                        ) in fSplitters"
                                        :key="splitter.key"
                                        class="rounded-md border border-sidebar-border/70 p-2 text-sm dark:border-sidebar-border"
                                    >
                                        <div class="flex items-center gap-2">
                                            <span
                                                class="w-6 shrink-0 text-center font-semibold"
                                                >{{ splitter.key }}</span
                                            >
                                            <Select v-model="splitter.ratio">
                                                <SelectTrigger class="w-24">
                                                    <SelectValue />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    <SelectItem
                                                        v-for="ratio in allSplitterRatios"
                                                        :key="ratio"
                                                        :value="ratio"
                                                    >
                                                        {{ ratio }}
                                                    </SelectItem>
                                                </SelectContent>
                                            </Select>
                                            <span
                                                class="text-xs text-muted-foreground"
                                                >dari</span
                                            >
                                            <Select
                                                :model-value="
                                                    splitter.from ?? 'input'
                                                "
                                                @update:model-value="
                                                    (value) =>
                                                        setSplitterSource(
                                                            splitter,
                                                            value,
                                                        )
                                                "
                                            >
                                                <SelectTrigger
                                                    class="min-w-0 flex-1"
                                                >
                                                    <SelectValue />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    <SelectItem value="input">
                                                        Input
                                                        {{
                                                            formType.toUpperCase()
                                                        }}
                                                    </SelectItem>
                                                    <SelectItem
                                                        v-for="source in splitterSourceOptions(
                                                            splitterIndex,
                                                        )"
                                                        :key="source"
                                                        :value="source"
                                                    >
                                                        Output
                                                        {{
                                                            outputLabel(
                                                                source,
                                                                fSplitters,
                                                                ponConfig,
                                                            )
                                                        }}
                                                    </SelectItem>
                                                </SelectContent>
                                            </Select>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon-sm"
                                                @click="
                                                    removeSplitter(
                                                        splitterIndex,
                                                    )
                                                "
                                            >
                                                <Trash2 class="size-3.5" />
                                            </Button>
                                        </div>
                                        <div
                                            class="mt-1.5 flex flex-wrap gap-1 pl-8 text-xs"
                                        >
                                            <span class="text-muted-foreground">
                                                In
                                                {{
                                                    formChain.splitters[
                                                        splitterIndex
                                                    ]?.input ?? '-'
                                                }}
                                                →
                                            </span>
                                            <span
                                                v-for="output in formChain
                                                    .splitters[splitterIndex]
                                                    ?.outputs ?? []"
                                                :key="output.output"
                                                class="rounded px-1"
                                                :class="
                                                    outputRoleClass(output.role)
                                                "
                                                :title="
                                                    outputRoleTitle(output.role)
                                                "
                                            >
                                                {{ output.output }}:
                                                {{ output.power ?? '-' }}
                                            </span>
                                        </div>
                                    </div>
                                </template>
                                <p class="text-xs text-muted-foreground">
                                    <span :class="outputRoleClass('client')"
                                        >Biru</span
                                    >
                                    = port client<template
                                        v-if="fSplitters.length > 0"
                                    >
                                        ({{
                                            formChain.clientOutputs.length
                                        }}
                                        port)</template
                                    >,
                                    <span :class="outputRoleClass('pass')"
                                        >kuning</span
                                    >
                                    = jalur lanjut ke ODC/ODP berikutnya, coret
                                    = masuk splitter lain.
                                </p>
                            </div>

                            <div
                                v-if="formType !== 'olt'"
                                class="grid grid-cols-3 gap-4 rounded-md border border-sidebar-border/70 p-3 text-sm dark:border-sidebar-border"
                            >
                                <div>
                                    <p class="text-xs text-muted-foreground">
                                        Power Masuk (dBm)
                                    </p>
                                    <p class="font-medium">
                                        {{ formInputDb ?? '-' }}
                                    </p>
                                </div>
                                <div>
                                    <p class="text-xs text-muted-foreground">
                                        Power Keluar (dBm)
                                    </p>
                                    <p
                                        class="font-medium"
                                        :class="
                                            statusStyle[formOutputStatus].text
                                        "
                                    >
                                        {{ formChain.outputDb ?? '-' }}
                                    </p>
                                </div>
                                <div>
                                    <p class="text-xs text-muted-foreground">
                                        Power ke ODP berikutnya (dBm)
                                    </p>
                                    <p
                                        class="font-medium"
                                        :class="
                                            statusStyle[formNextStatus].text
                                        "
                                    >
                                        {{ formChain.nextDb ?? '-' }}
                                    </p>
                                </div>
                            </div>

                            <div
                                v-for="warning in formPowerWarnings"
                                :key="warning.text!"
                                class="flex items-start gap-2 rounded-md border px-3 py-2 text-xs"
                                :class="statusStyle[warning.status].badge"
                            >
                                <AlertTriangle
                                    class="mt-0.5 size-3.5 shrink-0"
                                />
                                <span>{{ warning.text }}</span>
                            </div>
                        </div>
                    </div>

                    <p v-if="formError" class="text-sm text-destructive">
                        {{ formError }}
                    </p>

                    <DialogFooter>
                        <DialogClose as-child>
                            <Button variant="secondary" type="button"
                                >Batal</Button
                            >
                        </DialogClose>
                        <Button type="submit" :disabled="formProcessing">
                            <Spinner v-if="formProcessing" />
                            Simpan
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="isPortFormOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>
                        {{
                            portFormMode === 'create'
                                ? 'Tambah Sambungan Client'
                                : 'Edit Sambungan Client'
                        }}
                    </DialogTitle>
                </DialogHeader>

                <form class="space-y-4" @submit.prevent="submitPortForm">
                    <div class="grid grid-cols-2 gap-4">
                        <div class="grid gap-2">
                            <Label for="p-port-number">Nomor Port</Label>
                            <Input
                                id="p-port-number"
                                v-model="pPortNumber"
                                type="number"
                                min="1"
                                required
                            />
                        </div>
                        <div class="grid gap-2">
                            <Label for="p-label">Nama Client</Label>
                            <Input id="p-label" v-model="pLabel" />
                        </div>
                    </div>

                    <div class="grid gap-2">
                        <Label for="p-address">Alamat Client</Label>
                        <Input id="p-address" v-model="pClientAddress" />
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div class="grid gap-2">
                            <Label for="p-lat">Latitude</Label>
                            <Input
                                id="p-lat"
                                v-model="pLatitude"
                                type="number"
                                step="0.0000001"
                                placeholder="mis. -8.0954"
                            />
                        </div>
                        <div class="grid gap-2">
                            <Label for="p-lng">Longitude</Label>
                            <Input
                                id="p-lng"
                                v-model="pLongitude"
                                type="number"
                                step="0.0000001"
                                placeholder="mis. 112.1609"
                            />
                        </div>
                    </div>
                    <p class="text-xs text-muted-foreground">
                        Titik lokasi rumah client — disimpan untuk mode peta
                        geografis (plotting pin belum tersedia).
                    </p>

                    <div class="grid grid-cols-2 gap-4">
                        <div class="grid gap-2">
                            <Label for="p-cable-brought"
                                >Kabel Dibawa (meter)</Label
                            >
                            <Input
                                id="p-cable-brought"
                                v-model="pCableBrought"
                                type="number"
                                step="0.01"
                                min="0"
                            />
                        </div>
                        <div class="grid gap-2">
                            <Label for="p-cable-remaining"
                                >Kabel Sisa (meter)</Label
                            >
                            <Input
                                id="p-cable-remaining"
                                v-model="pCableRemaining"
                                type="number"
                                step="0.01"
                                min="0"
                            />
                        </div>
                    </div>
                    <p class="text-xs text-muted-foreground">
                        Kabel terpakai (dibawa − sisa) otomatis dihitung jadi
                        tambahan redaman ke daya di client.
                    </p>

                    <div
                        class="flex items-center justify-between rounded-md border border-sidebar-border/70 px-3 py-2 text-sm dark:border-sidebar-border"
                    >
                        <span class="text-xs text-muted-foreground"
                            >Perkiraan daya di client</span
                        >
                        <span
                            class="font-medium"
                            :class="statusStyle[portFormPowerStatus].text"
                        >
                            {{ portFormPowerDb ?? '-' }} dBm
                        </span>
                    </div>
                    <div
                        v-if="portFormPowerWarning"
                        class="flex items-start gap-2 rounded-md border px-3 py-2 text-xs"
                        :class="statusStyle[portFormPowerStatus].badge"
                    >
                        <AlertTriangle class="mt-0.5 size-3.5 shrink-0" />
                        <span>{{ portFormPowerWarning }}</span>
                    </div>

                    <div class="grid gap-2">
                        <Label for="p-splice">Catatan Sambungan</Label>
                        <textarea
                            id="p-splice"
                            v-model="pSpliceNotes"
                            rows="2"
                            placeholder="mis. ada 1 sambungan di tiang no. 5"
                            class="flex w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm"
                        ></textarea>
                    </div>

                    <div class="grid gap-2">
                        <Label for="p-foto">Foto Instalasi</Label>
                        <input
                            id="p-foto"
                            type="file"
                            accept="image/*"
                            class="text-sm"
                            @change="onFotoChange"
                        />
                        <a
                            v-if="portFormEditing?.foto_link"
                            :href="portFormEditing.foto_link"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex items-center gap-1 text-xs text-muted-foreground hover:underline"
                        >
                            <ExternalLink class="size-3" />
                            Lihat foto saat ini
                        </a>
                    </div>

                    <p v-if="portFormError" class="text-sm text-destructive">
                        {{ portFormError }}
                    </p>

                    <DialogFooter>
                        <DialogClose as-child>
                            <Button variant="secondary" type="button"
                                >Batal</Button
                            >
                        </DialogClose>
                        <Button type="submit" :disabled="portFormProcessing">
                            <Spinner v-if="portFormProcessing" />
                            Simpan
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>

<style scoped>
.diagram-grid {
    background-image: radial-gradient(
        circle,
        rgb(148 163 184 / 0.4) 1px,
        transparent 1px
    );
}

:global(.dark) .diagram-grid {
    background-image: radial-gradient(
        circle,
        rgb(148 163 184 / 0.25) 1px,
        transparent 1px
    );
}
</style>
