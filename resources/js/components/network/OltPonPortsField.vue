<script lang="ts">
export type PonPortRow = {
    is_active: boolean;
    /** Kept as text so an empty input stays empty instead of becoming 0. */
    output_power_dbm: string;
};

export type OltPonPortEntry = {
    id: number;
    pon_number: number;
    is_active: boolean;
    output_power_dbm: number | null;
};

/** Rows for the form from an OLT's saved PONs (PON N is row N). */
export function ponRowsFrom(ports: OltPonPortEntry[]): PonPortRow[] {
    const count = ports.reduce(
        (highest, port) => Math.max(highest, port.pon_number),
        0,
    );

    return Array.from({ length: count }, (_, index) => {
        const port = ports.find((p) => p.pon_number === index + 1);

        return {
            is_active: port?.is_active ?? false,
            output_power_dbm:
                port?.output_power_dbm != null
                    ? String(port.output_power_dbm)
                    : '',
        };
    });
}
</script>

<script setup lang="ts">
import { computed } from 'vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

const MAX_PON_PORTS = 64;

const rows = defineModel<PonPortRow[]>({ required: true });

defineProps<{
    /** Field errors keyed like the server's (`pon_ports.0.output_power_dbm`). */
    errors?: Record<string, string | undefined>;
}>();

const ponCount = computed({
    get: () => (rows.value.length > 0 ? String(rows.value.length) : ''),
    set: (value: string | number) => {
        // Clearing the box while retyping must not wipe the rows filled in.
        if (value === '' || value === null) {
            return;
        }

        const count = Math.min(
            Math.max(Math.trunc(Number(value) || 0), 0),
            MAX_PON_PORTS,
        );

        rows.value = Array.from(
            { length: count },
            (_, index) =>
                rows.value[index] ?? { is_active: true, output_power_dbm: '' },
        );
    },
});

function setActive(index: number, isActive: boolean) {
    rows.value = rows.value.map((row, i) =>
        i === index ? { ...row, is_active: isActive } : row,
    );
}

function setPower(index: number, value: string | number) {
    rows.value = rows.value.map((row, i) =>
        i === index ? { ...row, output_power_dbm: String(value) } : row,
    );
}

const activeCount = computed(
    () => rows.value.filter((row) => row.is_active).length,
);
</script>

<template>
    <div class="grid gap-2">
        <div class="flex items-end justify-between gap-4">
            <div class="grid gap-2">
                <Label for="olt-pon-count">Jumlah PON</Label>
                <Input
                    id="olt-pon-count"
                    v-model="ponCount"
                    type="number"
                    min="0"
                    :max="MAX_PON_PORTS"
                    step="1"
                    class="w-28"
                    placeholder="mis. 4"
                />
            </div>
            <p v-if="rows.length > 0" class="text-xs text-muted-foreground">
                {{ activeCount }} dari {{ rows.length }} PON aktif
            </p>
        </div>
        <p class="text-xs text-muted-foreground">
            ODC hanya bisa memilih PON yang aktif; power input ODC mengikuti
            nilai dBm di sini.
        </p>

        <div v-if="rows.length > 0" class="grid gap-1.5">
            <div v-for="(row, index) in rows" :key="index" class="grid gap-1">
                <div
                    class="flex items-center gap-2 rounded-md border border-sidebar-border/70 py-1 pr-1 pl-3 text-sm dark:border-sidebar-border"
                >
                    <span class="w-14 shrink-0 font-medium"
                        >PON {{ index + 1 }}</span
                    >
                    <div
                        class="inline-flex shrink-0 rounded-md border border-sidebar-border/70 p-0.5 text-xs dark:border-sidebar-border"
                        role="group"
                        :aria-label="`Status PON ${index + 1}`"
                    >
                        <button
                            type="button"
                            class="rounded px-2 py-0.5 transition-colors"
                            :class="
                                row.is_active
                                    ? 'bg-emerald-600 text-white'
                                    : 'text-muted-foreground hover:bg-muted'
                            "
                            :aria-pressed="row.is_active"
                            @click="setActive(index, true)"
                        >
                            Aktif
                        </button>
                        <button
                            type="button"
                            class="rounded px-2 py-0.5 transition-colors"
                            :class="
                                !row.is_active
                                    ? 'bg-muted font-medium text-foreground'
                                    : 'text-muted-foreground hover:bg-muted'
                            "
                            :aria-pressed="!row.is_active"
                            @click="setActive(index, false)"
                        >
                            Tidak Aktif
                        </button>
                    </div>
                    <div
                        v-if="row.is_active"
                        class="ml-auto flex items-center gap-1"
                    >
                        <Input
                            :model-value="row.output_power_dbm"
                            type="number"
                            step="0.01"
                            min="-60"
                            max="20"
                            required
                            class="h-8 w-24"
                            placeholder="dBm"
                            :aria-label="`Power PON ${index + 1} (dBm)`"
                            @update:model-value="setPower(index, $event)"
                        />
                        <span class="text-xs text-muted-foreground">dBm</span>
                    </div>
                </div>
                <p
                    v-if="errors?.[`pon_ports.${index}.output_power_dbm`]"
                    class="text-xs text-destructive"
                >
                    {{ errors[`pon_ports.${index}.output_power_dbm`] }}
                </p>
            </div>
        </div>
    </div>
</template>
