<script setup lang="ts">
import { useHttp } from '@inertiajs/vue3';
import { AlertTriangle } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import ClientSimulationController from '@/actions/App/Http/Controllers/Network/ClientSimulationController';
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
import { Spinner } from '@/components/ui/spinner';
import { powerStatusStyle, powerWarningText } from '@/lib/powerStatusStyle';
import { clientOutputsOf } from '@/lib/splitterChain';
import type { SplitterLossConfig, SplitterPower } from '@/lib/splitterChain';
import type { ClientSimulation } from '@/types';

type SimulatedOdp = {
    id: number;
    name: string;
    capacity_ports: number;
    splitter_powers: SplitterPower[] | null;
    ports: { port_number: number }[];
};

const props = defineProps<{
    odp: SimulatedOdp | null;
    config: SplitterLossConfig;
}>();

const open = defineModel<boolean>('open', { required: true });

const portNumber = ref('');
const cableM = ref('');
const result = ref<ClientSimulation | null>(null);
const error = ref<string | null>(null);

const http = useHttp({});

/** Every client port of the ODP, with the ones already in use flagged. */
const portOptions = computed(() => {
    if (!props.odp) {
        return [];
    }

    const outputs = clientOutputsOf(props.odp.splitter_powers);
    const count =
        outputs.length > 0 ? outputs.length : props.odp.capacity_ports;
    const used = new Set(props.odp.ports.map((port) => port.port_number));

    return Array.from({ length: count }, (_, index) => ({
        number: index + 1,
        output: outputs[index] ?? null,
        used: used.has(index + 1),
    }));
});

const freePorts = computed(() => portOptions.value.filter((p) => !p.used));

watch(open, (isOpen) => {
    if (!isOpen) {
        return;
    }

    portNumber.value = freePorts.value[0]
        ? String(freePorts.value[0].number)
        : '';
    cableM.value = '';
    result.value = null;
    error.value = null;
    simulate();
});

let debounce: ReturnType<typeof setTimeout> | undefined;

watch([portNumber, cableM], () => {
    clearTimeout(debounce);
    debounce = setTimeout(simulate, 300);
});

function simulate() {
    if (!props.odp || portNumber.value === '') {
        result.value = null;

        return;
    }

    error.value = null;

    const query: Record<string, string> = { port_number: portNumber.value };

    if (cableM.value !== '') {
        query.cable_m = cableM.value;
    }

    http.get(ClientSimulationController.url({ odp: props.odp.id }, { query }), {
        onSuccess: (response) => {
            result.value = response as ClientSimulation;
        },
        onError: (errors) => {
            result.value = null;
            error.value =
                Object.values(errors)[0] ?? 'Simulasi gagal dihitung.';
        },
    }).catch(() => {
        // Handled by onError above.
    });
}

const warning = computed(() =>
    result.value
        ? powerWarningText(
              'Perkiraan daya di ONT',
              result.value.final_power_db,
              result.value.status,
              props.config.powerThresholds,
          )
        : null,
);
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle
                    >Simulasi Pasang Client — {{ odp?.name }}</DialogTitle
                >
            </DialogHeader>

            <div class="space-y-4">
                <p class="text-xs text-muted-foreground">
                    Hanya perkiraan; tidak ada data yang disimpan.
                </p>

                <div class="grid grid-cols-2 gap-4">
                    <div class="grid gap-2">
                        <Label for="sim-port">Port</Label>
                        <Select v-model="portNumber">
                            <SelectTrigger id="sim-port" class="w-full">
                                <SelectValue placeholder="Pilih port" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="port in portOptions"
                                    :key="port.number"
                                    :value="String(port.number)"
                                    :disabled="port.used"
                                >
                                    Port {{ port.number
                                    }}<template v-if="port.output">
                                        ({{ port.output }})</template
                                    ><template v-if="port.used">
                                        · terpakai</template
                                    >
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                    <div class="grid gap-2">
                        <Label for="sim-cable">Panjang kabel drop (m)</Label>
                        <Input
                            id="sim-cable"
                            v-model="cableM"
                            type="number"
                            min="0"
                            step="1"
                            placeholder="mis. 150"
                        />
                    </div>
                </div>

                <p
                    v-if="portOptions.length > 0 && freePorts.length === 0"
                    class="text-xs text-muted-foreground"
                >
                    Semua port ODP ini sudah terpakai.
                </p>

                <div
                    v-if="result"
                    class="space-y-1 rounded-md border border-sidebar-border/70 p-3 text-sm dark:border-sidebar-border"
                >
                    <div class="flex justify-between text-xs">
                        <span class="text-muted-foreground"
                            >Power di port {{ result.port_output ?? '' }}</span
                        >
                        <span>{{ result.base_power_db ?? '-' }} dBm</span>
                    </div>
                    <div class="flex justify-between text-xs">
                        <span class="text-muted-foreground"
                            >Rugi kabel drop</span
                        >
                        <span>− {{ result.cable_loss_db ?? 0 }} dB</span>
                    </div>
                    <div class="flex justify-between text-xs">
                        <span class="text-muted-foreground"
                            >Rugi konektor/splice</span
                        >
                        <span>− {{ result.joint_loss_db }} dB</span>
                    </div>
                    <div
                        class="flex items-center justify-between border-t border-sidebar-border/70 pt-1 dark:border-sidebar-border"
                    >
                        <span class="font-medium">Perkiraan di ONT</span>
                        <span
                            class="rounded-md border px-2 py-0.5 font-medium"
                            :class="powerStatusStyle[result.status].badge"
                        >
                            {{ result.final_power_db ?? '-' }} dBm ·
                            {{ powerStatusStyle[result.status].label }}
                        </span>
                    </div>
                </div>

                <div
                    v-if="warning && result"
                    class="flex items-start gap-2 rounded-md border px-3 py-2 text-xs"
                    :class="powerStatusStyle[result.status].badge"
                >
                    <AlertTriangle class="mt-0.5 size-3.5 shrink-0" />
                    <span>{{ warning }}</span>
                </div>

                <p
                    v-if="http.processing"
                    class="flex items-center gap-2 text-xs text-muted-foreground"
                >
                    <Spinner /> Menghitung…
                </p>
                <p v-if="error" class="text-sm text-destructive">{{ error }}</p>
            </div>

            <DialogFooter>
                <DialogClose as-child>
                    <Button variant="secondary" type="button">Tutup</Button>
                </DialogClose>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
