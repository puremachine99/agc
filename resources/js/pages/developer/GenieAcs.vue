<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { ref } from 'vue';
import CollectionPanel from '@/components/genieacs/CollectionPanel.vue';
import DevicePanel from '@/components/genieacs/DevicePanel.vue';
import ResponseViewer from '@/components/genieacs/ResponseViewer.vue';
import type { CollectionName, Envelope } from '@/lib/genieacs';
import { index } from '@/routes/developer/genieacs';

defineProps<{
    baseUrl: string;
    tasks: string[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Developer', href: index() },
            { title: 'GenieACS', href: index() },
        ],
    },
});

type Tab = 'devices' | CollectionName;

const TABS: { key: Tab; label: string }[] = [
    { key: 'devices', label: 'Perangkat' },
    { key: 'tasks', label: 'Task' },
    { key: 'faults', label: 'Fault' },
    { key: 'presets', label: 'Preset' },
    { key: 'provisions', label: 'Provision' },
    { key: 'files', label: 'File' },
];

const tab = ref<Tab>('devices');
const response = ref<Envelope | null>(null);
</script>

<template>
    <Head title="GenieACS" />

    <div class="flex flex-col gap-4 p-4">
        <div>
            <h1 class="text-lg font-semibold">GenieACS</h1>
            <p class="text-sm text-muted-foreground">
                Uji coba API GenieACS (NBI) untuk modem. Hanya admin. Server:
                <code>{{ baseUrl }}</code>
                (diatur lewat <code>GENIEACS_URL</code> di .env). Perintah
                reboot, factory reset, dan ubah parameter bekerja pada modem
                sungguhan.
            </p>
        </div>

        <nav class="flex gap-2 overflow-x-auto">
            <button
                v-for="item in TABS"
                :key="item.key"
                type="button"
                class="rounded-md px-3 py-1.5 text-sm whitespace-nowrap transition-colors"
                :class="
                    item.key === tab
                        ? 'bg-primary font-medium text-primary-foreground'
                        : 'text-muted-foreground hover:bg-muted'
                "
                @click="tab = item.key"
            >
                {{ item.label }}
            </button>
        </nav>

        <DevicePanel
            v-if="tab === 'devices'"
            :tasks="tasks"
            @response="response = $event"
        />
        <CollectionPanel
            v-else
            :collection="tab"
            @response="response = $event"
        />

        <div class="flex flex-col gap-2">
            <h2 class="text-sm font-semibold">Jawaban terakhir</h2>
            <ResponseViewer :response="response" />
        </div>
    </div>
</template>
