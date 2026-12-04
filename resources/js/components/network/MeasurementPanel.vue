<script setup lang="ts">
import { useHttp } from '@inertiajs/vue3';
import { Check, Plus, Trash2, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import PowerMeasurementController from '@/actions/App/Http/Controllers/Network/PowerMeasurementController';
import { Button } from '@/components/ui/button';
import { measurementDeviation } from '@/lib/splitterChain';
import type { SplitterLossConfig } from '@/lib/splitterChain';
import type { PowerMeasurement } from '@/types';

const props = defineProps<{
    measurements: PowerMeasurement[];
    simulatedDb: number | null;
    /** What the reading is compared with, e.g. "Power Keluar". */
    simulatedLabel: string;
    config: SplitterLossConfig;
    canRecord: boolean;
    canDelete: boolean;
}>();

const emit = defineEmits<{ record: []; changed: [] }>();

const latest = computed(() => props.measurements[0] ?? null);
const deviation = computed(() =>
    measurementDeviation(
        latest.value?.power_dbm ?? null,
        props.simulatedDb,
        props.config,
    ),
);

const pendingDeleteId = ref<number | null>(null);
const deleteError = ref<string | null>(null);
const http = useHttp({});

function formatDate(value: string): string {
    return new Date(value).toLocaleString('id-ID', {
        dateStyle: 'medium',
        timeStyle: 'short',
    });
}

function formatDiff(diff: number): string {
    return `${diff > 0 ? '+' : ''}${diff} dB`;
}

function remove(measurement: PowerMeasurement) {
    deleteError.value = null;
    http.delete(
        PowerMeasurementController.destroy.url({ measurement: measurement.id }),
        {
            onSuccess: () => {
                pendingDeleteId.value = null;
                emit('changed');
            },
            onHttpException: () => {
                deleteError.value = 'Gagal menghapus hasil ukur.';

                return false;
            },
        },
    );
}
</script>

<template>
    <div class="space-y-2 text-xs">
        <div class="flex items-center justify-between gap-2">
            <p class="text-sm font-medium">Simulasi vs Ukur</p>
            <Button
                v-if="canRecord"
                type="button"
                size="sm"
                variant="secondary"
                @click="emit('record')"
            >
                <Plus class="size-3.5" />
                Catat ukur
            </Button>
        </div>

        <dl class="grid grid-cols-3 gap-2">
            <div
                class="rounded-md border border-sidebar-border/70 p-2 dark:border-sidebar-border"
            >
                <dt class="text-muted-foreground">
                    Simulasi ({{ simulatedLabel }})
                </dt>
                <dd class="font-medium">{{ simulatedDb ?? '-' }} dBm</dd>
            </div>
            <div
                class="rounded-md border border-sidebar-border/70 p-2 dark:border-sidebar-border"
            >
                <dt class="text-muted-foreground">Ukur terakhir</dt>
                <dd class="font-medium">
                    {{ latest ? `${latest.power_dbm} dBm` : '-' }}
                </dd>
            </div>
            <div
                class="rounded-md border p-2"
                :class="
                    deviation?.exceeds
                        ? 'border-red-600 bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-300'
                        : 'border-sidebar-border/70 dark:border-sidebar-border'
                "
                :title="`Disorot kalau selisih lebih dari ${config.measurementToleranceDb} dB`"
            >
                <dt :class="deviation?.exceeds ? '' : 'text-muted-foreground'">
                    Selisih
                </dt>
                <dd class="font-medium">
                    {{ deviation ? formatDiff(deviation.diff) : '-' }}
                </dd>
            </div>
        </dl>

        <p v-if="deviation?.exceeds" class="text-red-700 dark:text-red-400">
            Hasil ukur berbeda lebih dari
            {{ config.measurementToleranceDb }} dB dari simulasi. Cek
            konektor/sambungan atau perbarui data kabel dan splitter.
        </p>

        <p v-if="measurements.length === 0" class="text-muted-foreground">
            Belum ada hasil ukur OPM.
        </p>
        <ul
            v-else
            class="divide-y divide-sidebar-border/70 dark:divide-sidebar-border"
        >
            <li
                v-for="measurement in measurements"
                :key="measurement.id"
                class="flex items-start justify-between gap-2 py-1.5"
            >
                <div class="min-w-0">
                    <p>
                        <span class="font-medium"
                            >{{ measurement.power_dbm }} dBm</span
                        >
                        <span
                            v-if="measurement.wavelength_nm"
                            class="text-muted-foreground"
                        >
                            · {{ measurement.wavelength_nm }} nm</span
                        >
                    </p>
                    <p class="text-muted-foreground">
                        {{ formatDate(measurement.measured_at) }} ·
                        {{ measurement.measured_by?.name ?? 'Tidak diketahui' }}
                    </p>
                    <p
                        v-if="measurement.notes"
                        class="whitespace-pre-line text-muted-foreground"
                    >
                        {{ measurement.notes }}
                    </p>
                </div>
                <div v-if="canDelete" class="flex shrink-0 items-center gap-1">
                    <template v-if="pendingDeleteId === measurement.id">
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            class="text-destructive"
                            title="Ya, hapus"
                            :disabled="http.processing"
                            @click="remove(measurement)"
                        >
                            <Check class="size-3.5" />
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            title="Batal"
                            @click="pendingDeleteId = null"
                        >
                            <X class="size-3.5" />
                        </Button>
                    </template>
                    <Button
                        v-else
                        type="button"
                        variant="ghost"
                        size="icon-sm"
                        title="Hapus hasil ukur"
                        @click="pendingDeleteId = measurement.id"
                    >
                        <Trash2 class="size-3.5" />
                    </Button>
                </div>
            </li>
        </ul>

        <p v-if="deleteError" class="text-destructive">{{ deleteError }}</p>
    </div>
</template>
