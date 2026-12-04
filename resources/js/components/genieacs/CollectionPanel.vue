<script setup lang="ts">
import { Pencil, RefreshCw, RotateCcw, Trash2, Upload } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { confirmAction } from '@/composables/useConfirm';
import {
    callGenie,
    listCollection,
    PRESET_TEMPLATE,
    PROVISION_TEMPLATE,
    retryTask,
    uploadGenieFile,
} from '@/lib/genieacs';
import type { CollectionName, Envelope } from '@/lib/genieacs';
import { destroy, save } from '@/routes/developer/genieacs/collection';

const props = defineProps<{ collection: CollectionName }>();
const emit = defineEmits<{ response: [Envelope] }>();

type Item = Record<string, unknown> & { _id: string };

const LABELS: Record<CollectionName, string> = {
    tasks: 'Task tertunda',
    faults: 'Fault',
    presets: 'Preset',
    provisions: 'Provision',
    files: 'File',
};

const items = ref<Item[]>([]);
const loading = ref(false);
const saving = ref(false);

const editName = ref('');
const editContent = ref('');
const queryText = ref('');

const upName = ref('');
const upType = ref('1 Firmware Upgrade Image');
const upOui = ref('');
const upProductClass = ref('');
const upVersion = ref('');
const upFile = ref<File | null>(null);

const editable = computed(() =>
    ['presets', 'provisions'].includes(props.collection),
);

function resetEditor() {
    editName.value = '';
    editContent.value =
        props.collection === 'presets' ? PRESET_TEMPLATE : PROVISION_TEMPLATE;
}

async function load() {
    loading.value = true;
    const result = await listCollection(
        props.collection,
        queryText.value.trim() || undefined,
    );
    loading.value = false;
    emit('response', result);
    items.value = result.ok && Array.isArray(result.body) ? result.body : [];
}

watch(
    () => props.collection,
    () => {
        items.value = [];
        resetEditor();
        load();
    },
    { immediate: true },
);

function edit(item: Item) {
    editName.value = item._id;

    if (props.collection === 'provisions') {
        editContent.value = String(item.script ?? '');

        return;
    }

    const { _id, ...rest } = item;
    void _id;
    editContent.value = JSON.stringify(rest, null, 2);
}

async function saveItem() {
    if (!editName.value.trim()) {
        toast.error('Nama wajib diisi.');

        return;
    }

    saving.value = true;
    const result = await callGenie(
        'PUT',
        save.url({ collection: props.collection }),
        { name: editName.value.trim(), content: editContent.value },
    );
    saving.value = false;
    emit('response', result);

    if (result.ok) {
        toast.success('Tersimpan.');
        await load();
    } else {
        toast.error(`Gagal menyimpan (${result.status || 'ERR'})`);
    }
}

async function removeItem(item: Item) {
    const confirmed = await confirmAction({
        title: `Hapus ${LABELS[props.collection].toLowerCase()} ini?`,
        description: item._id,
        confirmLabel: 'Hapus',
        destructive: true,
    });

    if (!confirmed) {
        return;
    }

    const result = await callGenie(
        'DELETE',
        destroy.url({ collection: props.collection }),
        { item: item._id },
    );
    emit('response', result);

    if (result.ok) {
        await load();
    }
}

async function retry(item: Item) {
    const result = await retryTask(item._id);
    emit('response', result);

    if (result.ok) {
        toast.success('Task akan dicoba lagi di inform berikutnya.');
        await load();
    }
}

async function uploadFile() {
    if (!upFile.value || !upName.value.trim()) {
        toast.error('Nama file dan file wajib diisi.');

        return;
    }

    const form = new FormData();
    form.append('name', upName.value.trim());
    form.append('file', upFile.value);
    form.append('fileType', upType.value);
    form.append('oui', upOui.value);
    form.append('productClass', upProductClass.value);
    form.append('version', upVersion.value);

    saving.value = true;
    const result = await uploadGenieFile(form);
    saving.value = false;
    emit('response', result);

    if (result.ok) {
        toast.success('File terunggah.');
        await load();
    } else {
        toast.error(`Gagal mengunggah (${result.status || 'ERR'})`);
    }
}

function onFile(event: Event) {
    const file = (event.target as HTMLInputElement).files?.[0] ?? null;
    upFile.value = file;

    if (file && !upName.value) {
        upName.value = file.name;
    }
}
</script>

<template>
    <div class="flex flex-col gap-4">
        <div class="flex flex-wrap items-center gap-2">
            <h2 class="text-base font-semibold">
                {{ LABELS[collection] }} ({{ items.length }})
            </h2>
            <Input
                v-model="queryText"
                class="min-w-60 flex-1 font-mono text-xs"
                placeholder='Query MongoDB (opsional), mis. {"device":"202BC1-BM632w-000000"}'
                @keydown.enter="load"
            />
            <Button variant="outline" :disabled="loading" @click="load">
                <Spinner v-if="loading" />
                <RefreshCw v-else class="size-4" />
                Muat
            </Button>
        </div>

        <div class="flex flex-col gap-2">
            <p
                v-if="items.length === 0"
                class="rounded-lg border p-4 text-sm text-muted-foreground"
            >
                {{ loading ? 'Memuat…' : 'Kosong.' }}
            </p>
            <div
                v-for="item in items"
                :key="item._id"
                class="flex flex-col gap-2 rounded-lg border p-3"
            >
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <code class="text-sm font-medium break-all">
                        {{ item._id }}
                    </code>
                    <div class="flex gap-1">
                        <Button
                            v-if="collection === 'tasks'"
                            size="sm"
                            variant="outline"
                            @click="retry(item)"
                        >
                            <RotateCcw class="size-4" />
                            Coba lagi
                        </Button>
                        <Button
                            v-if="editable"
                            size="sm"
                            variant="outline"
                            @click="edit(item)"
                        >
                            <Pencil class="size-4" />
                            Edit
                        </Button>
                        <Button
                            size="sm"
                            variant="destructive"
                            @click="removeItem(item)"
                        >
                            <Trash2 class="size-4" />
                            Hapus
                        </Button>
                    </div>
                </div>
                <pre
                    class="max-h-48 overflow-auto rounded-md bg-muted p-2 text-xs break-all whitespace-pre-wrap"
                    >{{ JSON.stringify(item, null, 2) }}</pre>
            </div>
        </div>

        <div v-if="editable" class="flex flex-col gap-2 rounded-lg border p-3">
            <h3 class="text-sm font-semibold">
                {{ editName ? 'Simpan' : 'Buat' }}
                {{ collection === 'presets' ? 'preset' : 'provision' }}
            </h3>
            <p class="text-xs text-muted-foreground">
                {{
                    collection === 'presets'
                        ? 'Isi berupa JSON: weight, precondition (string JSON), configurations.'
                        : 'Isi berupa kode JavaScript provision.'
                }}
                Nama yang sama akan menimpa yang lama.
            </p>
            <Input v-model="editName" placeholder="Nama" class="max-w-sm" />
            <textarea
                v-model="editContent"
                rows="10"
                spellcheck="false"
                class="rounded-md border border-input bg-transparent p-3 font-mono text-xs"
            />
            <div>
                <Button :disabled="saving" @click="saveItem">
                    <Spinner v-if="saving" />
                    Simpan
                </Button>
            </div>
        </div>

        <div
            v-if="collection === 'files'"
            class="flex flex-col gap-2 rounded-lg border p-3"
        >
            <h3 class="text-sm font-semibold">Unggah file</h3>
            <input type="file" @change="onFile" />
            <div class="grid gap-2 sm:grid-cols-2">
                <Input v-model="upName" placeholder="Nama file di GenieACS" />
                <Input v-model="upType" placeholder="fileType" />
                <Input v-model="upOui" placeholder="OUI (opsional)" />
                <Input
                    v-model="upProductClass"
                    placeholder="Product class (opsional)"
                />
                <Input v-model="upVersion" placeholder="Versi (opsional)" />
            </div>
            <div>
                <Button :disabled="saving" @click="uploadFile">
                    <Spinner v-if="saving" />
                    <Upload v-else class="size-4" />
                    Unggah
                </Button>
            </div>
        </div>
    </div>
</template>
