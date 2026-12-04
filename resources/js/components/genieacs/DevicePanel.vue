<script setup lang="ts">
import { Play, Plus, RefreshCw, Search, Trash2, X } from '@lucide/vue';
import { computed, onMounted, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { confirmAction } from '@/composables/useConfirm';
import {
    callGenie,
    castValue,
    changeTag,
    flattenDevice,
    listDevices,
    loadVariables,
    RISKY_TASKS,
    runTask,
    saveVariables,
    TASK_TEMPLATES,
} from '@/lib/genieacs';
import type { Envelope, RouterVariable } from '@/lib/genieacs';
import { destroy as destroyDevice } from '@/routes/developer/genieacs/devices';

defineProps<{ tasks: string[] }>();
const emit = defineEmits<{ response: [Envelope] }>();

type DeviceRow = {
    _id: string;
    _lastInform?: string;
    _tags?: string[];
    _deviceId?: {
        _Manufacturer?: string;
        _ProductClass?: string;
        _SerialNumber?: string;
    };
};

const PROJECTION = '_id,_lastInform,_tags,_deviceId';

const search = ref('');
const rawQuery = ref('');
const limit = ref(50);
const rows = ref<DeviceRow[]>([]);
const listing = ref(false);

const selectedId = ref<string | null>(null);
const device = ref<Record<string, unknown> | null>(null);
const loadingDevice = ref(false);
const busy = ref(false);

const variables = ref<RouterVariable[]>(loadVariables());
const newLabel = ref('');
const newPath = ref('');
const draftValues = ref<Record<string, string>>({});
const paramFilter = ref('');
const newTag = ref('');

const taskName = ref('getParameterValues');
const taskBody = ref(
    JSON.stringify(TASK_TEMPLATES.getParameterValues, null, 2),
);
const connectionRequest = ref(true);
const timeoutMs = ref(5000);

watch(variables, (list) => saveVariables(list), { deep: true });

watch(taskName, (name) => {
    taskBody.value = JSON.stringify(TASK_TEMPLATES[name] ?? { name }, null, 2);
});

const params = computed(() => flattenDevice(device.value));
const paramByPath = computed(
    () => new Map(params.value.map((param) => [param.path, param])),
);

const filteredParams = computed(() => {
    const needle = paramFilter.value.trim().toLowerCase();

    if (!needle) {
        return params.value.slice(0, 100);
    }

    return params.value
        .filter(
            (param) =>
                param.path.toLowerCase().includes(needle) ||
                String(param.value).toLowerCase().includes(needle),
        )
        .slice(0, 100);
});

const tags = computed(
    () => (device.value?._tags as string[] | undefined) ?? [],
);

function searchQuery(): string | undefined {
    if (rawQuery.value.trim()) {
        return rawQuery.value.trim();
    }

    const term = search.value.trim();

    if (!term) {
        return undefined;
    }

    const regex = { $regex: term, $options: 'i' };

    return JSON.stringify({
        $or: [{ _id: regex }, { '_deviceId._SerialNumber': regex }],
    });
}

async function loadList() {
    listing.value = true;
    const result = await listDevices({
        query: searchQuery(),
        projection: PROJECTION,
        limit: limit.value,
    });
    listing.value = false;
    emit('response', result);

    rows.value = result.ok && Array.isArray(result.body) ? result.body : [];

    if (!result.ok) {
        toast.error(`Gagal memuat perangkat (${result.status || 'ERR'})`);
    }
}

async function loadDevice(id: string, silent = false) {
    loadingDevice.value = true;
    const result = await listDevices({ id });
    loadingDevice.value = false;

    if (!silent || !result.ok) {
        emit('response', result);
    }

    const found =
        result.ok && Array.isArray(result.body) ? result.body[0] : null;
    device.value = found ?? null;

    if (!found && result.ok) {
        toast.error('Perangkat tidak ditemukan.');
    }
}

function select(id: string) {
    selectedId.value = id;
    draftValues.value = {};
    loadDevice(id);
}

/** Run a task, show GenieACS' answer, then refresh the device so new values appear. */
async function execute(
    task: Record<string, unknown>,
    options: { connection?: boolean; timeout?: number | null } = {},
) {
    if (!selectedId.value) {
        return null;
    }

    if (RISKY_TASKS.includes(String(task.name))) {
        const confirmed = await confirmAction({
            title: `Jalankan "${task.name}" pada modem ini?`,
            description: selectedId.value,
            confirmLabel: 'Jalankan',
            destructive: task.name === 'factoryReset',
        });

        if (!confirmed) {
            return null;
        }
    }

    busy.value = true;
    const result = await runTask(
        selectedId.value,
        task,
        options.connection ?? connectionRequest.value,
        options.timeout === undefined
            ? Number(timeoutMs.value) || null
            : options.timeout,
    );
    busy.value = false;
    emit('response', result);

    if (result.status === 200) {
        toast.success('Task dijalankan.');
        await loadDevice(selectedId.value, true);
    } else if (result.status === 202) {
        toast.info('Task diantrekan, jalan di inform berikutnya.');
    } else {
        toast.error(`Task gagal (${result.status || 'ERR'})`);
    }

    return result;
}

function readVariables(list: RouterVariable[]) {
    return execute({
        name: 'getParameterValues',
        parameterNames: list.map((variable) => variable.path),
    });
}

function setVariable(variable: RouterVariable) {
    const raw = draftValues.value[variable.path];

    if (raw === undefined) {
        return;
    }

    const type = paramByPath.value.get(variable.path)?.type ?? 'xsd:string';

    return execute({
        name: 'setParameterValues',
        parameterValues: [[variable.path, castValue(raw, type), type]],
    });
}

function addVariable(path = newPath.value, label = newLabel.value) {
    const cleanPath = path.trim();

    if (!cleanPath || variables.value.some((v) => v.path === cleanPath)) {
        return;
    }

    variables.value.push({ label: label.trim() || cleanPath, path: cleanPath });
    newPath.value = '';
    newLabel.value = '';
}

function runCustomTask() {
    let task: Record<string, unknown>;

    try {
        task = JSON.parse(taskBody.value);
    } catch {
        toast.error('Isi task bukan JSON yang valid.');

        return;
    }

    return execute(task);
}

async function toggleTag(tag: string, adding: boolean) {
    if (!selectedId.value || !tag.trim()) {
        return;
    }

    const result = await changeTag(selectedId.value, tag.trim(), adding);
    emit('response', result);

    if (result.ok) {
        newTag.value = '';
        await loadDevice(selectedId.value, true);
        await loadList();
    }
}

async function removeDevice() {
    if (!selectedId.value) {
        return;
    }

    const confirmed = await confirmAction({
        title: 'Hapus perangkat dari GenieACS?',
        description:
            'Hanya menghapus catatannya; modem muncul lagi saat melakukan inform berikutnya.',
        confirmLabel: 'Hapus',
        destructive: true,
    });

    if (!confirmed) {
        return;
    }

    const result = await callGenie('DELETE', destroyDevice.url(), {
        device: selectedId.value,
    });
    emit('response', result);

    if (result.ok) {
        selectedId.value = null;
        device.value = null;
        await loadList();
    }
}

function formatValue(value: unknown): string {
    return typeof value === 'string' ? value : JSON.stringify(value);
}

function modelOf(row: DeviceRow): string {
    return [row._deviceId?._Manufacturer, row._deviceId?._ProductClass]
        .filter(Boolean)
        .join(' ');
}

onMounted(loadList);
</script>

<template>
    <div class="flex flex-col gap-4">
        <div class="flex flex-col gap-2 rounded-lg border p-3">
            <div class="flex flex-wrap gap-2">
                <div class="relative min-w-60 flex-1">
                    <Search
                        class="absolute top-2.5 left-2.5 size-4 text-muted-foreground"
                    />
                    <Input
                        v-model="search"
                        class="pl-8"
                        placeholder="Cari ID atau serial (regex, tanpa huruf besar/kecil)…"
                        @keydown.enter="loadList"
                    />
                </div>
                <Input
                    v-model.number="limit"
                    type="number"
                    min="1"
                    max="200"
                    class="w-24"
                    aria-label="Batas"
                />
                <Button :disabled="listing" @click="loadList">
                    <Spinner v-if="listing" />
                    <RefreshCw v-else class="size-4" />
                    Muat
                </Button>
            </div>
            <Input
                v-model="rawQuery"
                class="font-mono text-xs"
                placeholder='Query MongoDB mentah (menggantikan pencarian di atas), mis. {"_tags":"test"}'
                @keydown.enter="loadList"
            />
        </div>

        <div class="overflow-x-auto rounded-lg border">
            <table class="w-full text-sm">
                <thead
                    class="bg-muted/50 text-left text-xs text-muted-foreground"
                >
                    <tr>
                        <th class="px-3 py-2">ID</th>
                        <th class="px-3 py-2">Perangkat</th>
                        <th class="px-3 py-2">Serial</th>
                        <th class="px-3 py-2">Inform terakhir</th>
                        <th class="px-3 py-2">Tag</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="row in rows"
                        :key="row._id"
                        class="cursor-pointer border-t hover:bg-muted/40"
                        :class="{ 'bg-muted/60': row._id === selectedId }"
                        @click="select(row._id)"
                    >
                        <td class="px-3 py-2 font-mono text-xs">
                            {{ row._id }}
                        </td>
                        <td class="px-3 py-2">{{ modelOf(row) || '-' }}</td>
                        <td class="px-3 py-2">
                            {{ row._deviceId?._SerialNumber ?? '-' }}
                        </td>
                        <td class="px-3 py-2 whitespace-nowrap">
                            {{ row._lastInform ?? '-' }}
                        </td>
                        <td class="px-3 py-2">
                            <Badge
                                v-for="tag in row._tags ?? []"
                                :key="tag"
                                variant="secondary"
                                class="mr-1"
                            >
                                {{ tag }}
                            </Badge>
                        </td>
                    </tr>
                    <tr v-if="rows.length === 0">
                        <td
                            colspan="5"
                            class="px-3 py-6 text-center text-muted-foreground"
                        >
                            {{ listing ? 'Memuat…' : 'Tidak ada perangkat.' }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <section
            v-if="selectedId"
            class="flex flex-col gap-4 rounded-lg border p-4"
        >
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div class="min-w-0">
                    <h2 class="text-base font-semibold">Detail perangkat</h2>
                    <p
                        class="font-mono text-xs break-all text-muted-foreground"
                    >
                        {{ selectedId }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        {{ params.length }} parameter · inform terakhir
                        {{ (device?._lastInform as string) ?? '-' }}
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <Button
                        variant="outline"
                        size="sm"
                        :disabled="loadingDevice"
                        @click="loadDevice(selectedId!)"
                    >
                        <Spinner v-if="loadingDevice" />
                        <RefreshCw v-else class="size-4" />
                        Muat ulang
                    </Button>
                    <Button
                        variant="outline"
                        size="sm"
                        :disabled="busy"
                        @click="
                            execute({ name: 'refreshObject', objectName: '' })
                        "
                    >
                        Refresh semua parameter
                    </Button>
                    <Button
                        variant="outline"
                        size="sm"
                        :disabled="busy"
                        @click="execute({ name: 'reboot' })"
                    >
                        Reboot
                    </Button>
                    <Button
                        variant="destructive"
                        size="sm"
                        :disabled="busy"
                        @click="execute({ name: 'factoryReset' })"
                    >
                        Factory reset
                    </Button>
                    <Button
                        variant="destructive"
                        size="sm"
                        @click="removeDevice"
                    >
                        <Trash2 class="size-4" />
                        Hapus
                    </Button>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <span class="text-sm text-muted-foreground">Tag:</span>
                <Badge v-for="tag in tags" :key="tag" variant="secondary">
                    {{ tag }}
                    <button
                        type="button"
                        class="ml-1"
                        :aria-label="`Hapus tag ${tag}`"
                        @click="toggleTag(tag, false)"
                    >
                        <X class="size-3" />
                    </button>
                </Badge>
                <Input
                    v-model="newTag"
                    class="h-8 w-36"
                    placeholder="tag baru"
                    @keydown.enter="toggleTag(newTag, true)"
                />
                <Button
                    size="sm"
                    variant="outline"
                    @click="toggleTag(newTag, true)"
                >
                    <Plus class="size-4" />
                </Button>
            </div>

            <div class="flex flex-col gap-2">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h3 class="text-sm font-semibold">Variabel router</h3>
                        <p class="text-xs text-muted-foreground">
                            Tulis sendiri parameter mana yang dipantau. Daftar
                            ini tersimpan di browser ini. Baca meminta nilai
                            terbaru dari modem; Set menulis nilai baru ke modem.
                        </p>
                    </div>
                    <Button
                        size="sm"
                        :disabled="busy || variables.length === 0"
                        @click="readVariables(variables)"
                    >
                        <Spinner v-if="busy" />
                        Baca semua
                    </Button>
                </div>

                <div class="overflow-x-auto rounded-md border">
                    <table class="w-full text-sm">
                        <tbody>
                            <tr
                                v-for="variable in variables"
                                :key="variable.path"
                                class="border-t first:border-t-0"
                            >
                                <td class="px-3 py-2 align-top">
                                    <div class="font-medium">
                                        {{ variable.label }}
                                    </div>
                                    <div
                                        class="font-mono text-xs break-all text-muted-foreground"
                                    >
                                        {{ variable.path }}
                                    </div>
                                </td>
                                <td class="px-3 py-2 align-top">
                                    <template
                                        v-if="paramByPath.get(variable.path)"
                                    >
                                        <div class="break-all">
                                            {{
                                                formatValue(
                                                    paramByPath.get(
                                                        variable.path,
                                                    )!.value,
                                                )
                                            }}
                                        </div>
                                        <div
                                            class="text-xs text-muted-foreground"
                                        >
                                            {{
                                                paramByPath.get(variable.path)!
                                                    .type
                                            }}
                                            ·
                                            {{
                                                paramByPath.get(variable.path)!
                                                    .writable
                                                    ? 'bisa diubah'
                                                    : 'hanya baca'
                                            }}
                                        </div>
                                    </template>
                                    <span v-else class="text-muted-foreground">
                                        belum ada di data
                                    </span>
                                </td>
                                <td class="px-3 py-2 align-top">
                                    <div class="flex gap-1">
                                        <Input
                                            v-model="draftValues[variable.path]"
                                            class="h-8 w-40"
                                            placeholder="nilai baru"
                                        />
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            :disabled="
                                                busy ||
                                                draftValues[variable.path] ===
                                                    undefined
                                            "
                                            @click="setVariable(variable)"
                                        >
                                            Set
                                        </Button>
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            :disabled="busy"
                                            @click="readVariables([variable])"
                                        >
                                            Baca
                                        </Button>
                                        <Button
                                            size="icon-sm"
                                            variant="ghost"
                                            aria-label="Hapus variabel"
                                            @click="
                                                variables = variables.filter(
                                                    (v) =>
                                                        v.path !==
                                                        variable.path,
                                                )
                                            "
                                        >
                                            <X class="size-4" />
                                        </Button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="flex flex-wrap gap-2">
                    <Input
                        v-model="newLabel"
                        class="w-44"
                        placeholder="Nama (opsional)"
                    />
                    <Input
                        v-model="newPath"
                        class="min-w-72 flex-1 font-mono text-xs"
                        placeholder="Path parameter, mis. InternetGatewayDevice.DeviceInfo.UpTime"
                        @keydown.enter="addVariable()"
                    />
                    <Button variant="outline" @click="addVariable()">
                        <Plus class="size-4" />
                        Tambah variabel
                    </Button>
                </div>
            </div>

            <div class="flex flex-col gap-2">
                <h3 class="text-sm font-semibold">Jalankan task</h3>
                <div class="flex flex-wrap items-center gap-2">
                    <select
                        v-model="taskName"
                        class="h-9 rounded-md border border-input bg-transparent px-3 text-sm"
                    >
                        <option v-for="task in tasks" :key="task" :value="task">
                            {{ task }}
                        </option>
                    </select>
                    <label class="flex items-center gap-2 text-sm">
                        <input v-model="connectionRequest" type="checkbox" />
                        Connection request (jalan sekarang)
                    </label>
                    <label class="flex items-center gap-2 text-sm">
                        Timeout (ms)
                        <Input
                            v-model.number="timeoutMs"
                            type="number"
                            class="h-8 w-24"
                        />
                    </label>
                    <Button :disabled="busy" @click="runCustomTask">
                        <Spinner v-if="busy" />
                        <Play v-else class="size-4" />
                        Jalankan
                    </Button>
                </div>
                <textarea
                    v-model="taskBody"
                    rows="8"
                    spellcheck="false"
                    class="rounded-md border border-input bg-transparent p-3 font-mono text-xs"
                />
            </div>

            <div class="flex flex-col gap-2">
                <h3 class="text-sm font-semibold">Semua parameter</h3>
                <Input
                    v-model="paramFilter"
                    placeholder="Filter path atau nilai (maks. 100 baris tampil)…"
                />
                <div class="max-h-96 overflow-auto rounded-md border">
                    <table class="w-full text-xs">
                        <tbody>
                            <tr
                                v-for="param in filteredParams"
                                :key="param.path"
                                class="border-t first:border-t-0"
                            >
                                <td class="px-3 py-1.5 font-mono break-all">
                                    {{ param.path }}
                                </td>
                                <td class="px-3 py-1.5 break-all">
                                    {{ formatValue(param.value) }}
                                </td>
                                <td
                                    class="px-3 py-1.5 whitespace-nowrap text-muted-foreground"
                                >
                                    {{ param.type }}
                                </td>
                                <td class="px-3 py-1.5">
                                    <Button
                                        size="icon-sm"
                                        variant="ghost"
                                        aria-label="Jadikan variabel"
                                        @click="addVariable(param.path)"
                                    >
                                        <Plus class="size-4" />
                                    </Button>
                                </td>
                            </tr>
                            <tr v-if="filteredParams.length === 0">
                                <td
                                    class="px-3 py-4 text-center text-muted-foreground"
                                >
                                    Tidak ada parameter. Coba "Refresh semua
                                    parameter" dulu.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    </div>
</template>
