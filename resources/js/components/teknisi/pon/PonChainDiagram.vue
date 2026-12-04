<script setup lang="ts">
import { onMounted, ref } from 'vue';
import WorkOrderController from '@/actions/App/Http/Controllers/Teknisi/WorkOrderController';
import { Skeleton } from '@/components/ui/skeleton';
import PonOdcBranch from './PonOdcBranch.vue';
import type { PonDiagram } from './types';

/**
 * The single PON of the client on a maintenance job: OLT, PON port, ODC,
 * ODP and every client on it, with the path to the broken client marked.
 */
const props = defineProps<{
    workOrderId: number;
}>();

const diagram = ref<PonDiagram | null>(null);
const loading = ref(true);
const failed = ref(false);

onMounted(async () => {
    try {
        const response = await fetch(
            WorkOrderController.ponDiagram.url(props.workOrderId),
            {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            },
        );

        if (!response.ok) {
            throw new Error(String(response.status));
        }

        diagram.value = (await response.json()).diagram;
    } catch {
        failed.value = true;
    } finally {
        loading.value = false;
    }
});
</script>

<template>
    <div
        class="grid gap-2 rounded-md border border-sidebar-border/70 p-3 text-sm dark:border-sidebar-border"
    >
        <p class="font-medium">Jalur PON client</p>

        <div v-if="loading" class="space-y-2">
            <Skeleton class="h-5 w-40" />
            <Skeleton class="ml-4 h-5 w-48" />
            <Skeleton class="ml-8 h-5 w-56" />
        </div>

        <p v-else-if="failed" class="text-xs text-destructive">
            Diagram gagal dimuat. Coba buka ulang.
        </p>

        <p v-else-if="!diagram" class="text-xs text-muted-foreground">
            Client belum terdaftar di jaringan (belum terhubung ke ODP/ODC).
        </p>

        <div v-else class="overflow-x-auto">
            <div
                class="inline-flex items-center gap-2 rounded-md border px-2 py-1 text-xs font-medium"
            >
                <span>{{
                    diagram.olt ? `OLT ${diagram.olt.code}` : 'OLT ?'
                }}</span>
                <span
                    v-if="diagram.pon_port !== null"
                    class="text-muted-foreground"
                >
                    PON {{ diagram.pon_port }}
                </span>
            </div>
            <ul class="mt-1 space-y-1">
                <PonOdcBranch
                    v-for="odc in diagram.odcs"
                    :key="odc.id"
                    :node="odc"
                    :client-id="diagram.client_id"
                />
            </ul>
            <p class="mt-2 text-xs text-muted-foreground">
                Merah: client ini. Garis biru: jalurnya dari OLT. Putus-putus:
                client tidak aktif.
            </p>
        </div>
    </div>
</template>
