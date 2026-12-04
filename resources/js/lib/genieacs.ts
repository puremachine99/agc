import { collection, devices } from '@/routes/developer/genieacs';
import { upload } from '@/routes/developer/genieacs/files';
import {
    add as addTag,
    remove as removeTag,
} from '@/routes/developer/genieacs/tags';
import { enqueue, retry } from '@/routes/developer/genieacs/tasks';

/** What the server returns for every call: GenieACS' own answer, unmodified. */
export type Envelope = {
    ok: boolean;
    status: number;
    method: string;
    url: string;
    body: unknown;
};

export type CollectionName =
    'tasks' | 'faults' | 'presets' | 'provisions' | 'files';

export type DeviceParam = {
    path: string;
    value: unknown;
    type: string | null;
    writable: boolean | null;
    timestamp: string | null;
};

export type RouterVariable = { label: string; path: string };

function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);

    return match ? decodeURIComponent(match[1]) : '';
}

/**
 * Call one of our own GenieACS endpoints. Errors that never reached GenieACS
 * (validation, permission, expired session) are wrapped in the same envelope,
 * so the page shows every outcome the same way.
 */
export async function callGenie(
    method: 'GET' | 'POST' | 'PUT' | 'DELETE',
    url: string,
    payload?: Record<string, unknown> | FormData,
): Promise<Envelope> {
    const send = method === 'GET' ? undefined : payload;

    try {
        const response = await fetch(url, {
            method,
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': xsrfToken(),
                ...(send && !(send instanceof FormData)
                    ? { 'Content-Type': 'application/json' }
                    : {}),
            },
            body:
                send instanceof FormData
                    ? send
                    : send
                      ? JSON.stringify(send)
                      : undefined,
        });

        const data = await response.json().catch(() => null);

        if (response.ok && data && typeof data.status === 'number') {
            return data as Envelope;
        }

        return {
            ok: false,
            status: response.status,
            method,
            url,
            body: data ?? response.statusText,
        };
    } catch (error) {
        return {
            ok: false,
            status: 0,
            method,
            url,
            body: String(error),
        };
    }
}

export function listDevices(params: {
    query?: string;
    projection?: string;
    limit?: number;
    id?: string;
}): Promise<Envelope> {
    return callGenie('GET', devices.url({ query: { ...params } }));
}

export function runTask(
    device: string,
    task: Record<string, unknown>,
    connectionRequest: boolean,
    timeout: number | null,
): Promise<Envelope> {
    return callGenie('POST', enqueue.url(), {
        device,
        task,
        connection_request: connectionRequest,
        timeout,
    });
}

export function changeTag(
    device: string,
    tag: string,
    adding: boolean,
): Promise<Envelope> {
    return callGenie(
        adding ? 'POST' : 'DELETE',
        (adding ? addTag : removeTag).url(),
        { device, tag },
    );
}

export function listCollection(
    name: CollectionName,
    query?: string,
): Promise<Envelope> {
    return callGenie(
        'GET',
        collection.url({ collection: name }, { query: query ? { query } : {} }),
    );
}

export function retryTask(item: string): Promise<Envelope> {
    return callGenie('POST', retry.url(), { item });
}

export function uploadGenieFile(form: FormData): Promise<Envelope> {
    return callGenie('POST', upload.url(), form);
}

/**
 * The device document is a tree: a node with `_value` is a parameter, any
 * other node is an object holding more. Underscore keys are metadata.
 */
export function flattenDevice(
    device: Record<string, unknown> | null,
): DeviceParam[] {
    const params: DeviceParam[] = [];

    function walk(node: Record<string, unknown>, prefix: string) {
        for (const [key, child] of Object.entries(node)) {
            if (key.startsWith('_') || typeof child !== 'object' || !child) {
                continue;
            }

            const path = prefix ? `${prefix}.${key}` : key;
            const item = child as Record<string, unknown>;

            if ('_value' in item) {
                params.push({
                    path,
                    value: item._value,
                    type: (item._type as string) ?? null,
                    writable: (item._writable as boolean) ?? null,
                    timestamp: (item._timestamp as string) ?? null,
                });
            } else {
                walk(item, path);
            }
        }
    }

    if (device) {
        walk(device, '');
    }

    return params;
}

/** Turn what was typed into the value GenieACS expects for a parameter type. */
export function castValue(raw: string, type: string | null): unknown {
    if (type === 'xsd:boolean') {
        return raw.trim().toLowerCase() === 'true' || raw.trim() === '1';
    }

    if (type && /xsd:(int|unsignedInt|long|unsignedLong)/.test(type)) {
        return Number(raw);
    }

    return raw;
}

export const TASK_TEMPLATES: Record<string, Record<string, unknown>> = {
    getParameterValues: {
        name: 'getParameterValues',
        parameterNames: [
            'InternetGatewayDevice.DeviceInfo.ModelName',
            'InternetGatewayDevice.DeviceInfo.SoftwareVersion',
        ],
    },
    refreshObject: {
        name: 'refreshObject',
        objectName: 'InternetGatewayDevice.LANDevice.1.WLANConfiguration',
    },
    setParameterValues: {
        name: 'setParameterValues',
        parameterValues: [
            [
                'InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.SSID',
                'NamaWiFiBaru',
                'xsd:string',
            ],
        ],
    },
    addObject: {
        name: 'addObject',
        objectName:
            'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection',
    },
    deleteObject: {
        name: 'deleteObject',
        objectName:
            'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1',
    },
    reboot: { name: 'reboot' },
    factoryReset: { name: 'factoryReset' },
    download: { name: 'download', file: 'nama-file-firmware.bin' },
};

/** Tasks that wipe or restart the modem: always asked to confirm. */
export const RISKY_TASKS = [
    'reboot',
    'factoryReset',
    'deleteObject',
    'download',
];

export const PRESET_TEMPLATE = JSON.stringify(
    {
        weight: 0,
        precondition: '{"_tags": "test"}',
        configurations: [
            {
                type: 'value',
                name: 'InternetGatewayDevice.ManagementServer.PeriodicInformInterval',
                value: '300',
            },
        ],
    },
    null,
    2,
);

export const PROVISION_TEMPLATE = 'log("Provision started at " + now);';

/** Starting list of router variables; the admin edits it in the device detail. */
export const DEFAULT_VARIABLES: RouterVariable[] = [
    { label: 'Merk', path: 'InternetGatewayDevice.DeviceInfo.Manufacturer' },
    { label: 'Model', path: 'InternetGatewayDevice.DeviceInfo.ModelName' },
    {
        label: 'Versi firmware',
        path: 'InternetGatewayDevice.DeviceInfo.SoftwareVersion',
    },
    { label: 'Serial', path: 'InternetGatewayDevice.DeviceInfo.SerialNumber' },
    {
        label: 'SSID WiFi',
        path: 'InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.SSID',
    },
    {
        label: 'Password WiFi',
        path: 'InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.PreSharedKey.1.PreSharedKey',
    },
    {
        label: 'PPPoE username',
        path: 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1.Username',
    },
    {
        label: 'IP WAN',
        path: 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1.ExternalIPAddress',
    },
];

const VARIABLES_KEY = 'genieacs.variables.v1';

export function loadVariables(): RouterVariable[] {
    try {
        const saved = localStorage.getItem(VARIABLES_KEY);

        if (saved) {
            return JSON.parse(saved) as RouterVariable[];
        }
    } catch {
        // Private mode or corrupt value: fall back to the defaults.
    }

    return DEFAULT_VARIABLES.map((variable) => ({ ...variable }));
}

export function saveVariables(variables: RouterVariable[]): void {
    try {
        localStorage.setItem(VARIABLES_KEY, JSON.stringify(variables));
    } catch {
        // Not persisted; the list still works for this visit.
    }
}
