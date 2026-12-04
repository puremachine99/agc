<script setup lang="ts">
import { useHttp } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import JointBoxController from '@/actions/App/Http/Controllers/Network/JointBoxController';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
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

export type FiberColors = Record<string, { label: string; hex: string }>;

export type JointBoxConfig = {
    coreCounts: number[];
    fiberColors: FiberColors;
};

export type JointBoxEntry = {
    id: number;
    odc_id: number;
    code: string;
    name: string;
    core_count: number;
    cable_color: string | null;
    core_colors: string[] | null;
    latitude: number | null;
    longitude: number | null;
    diagram_x: number | null;
    diagram_y: number | null;
    notes: string | null;
    updated_by: { id: number; name: string } | null;
    updated_at: string;
};

const props = defineProps<{
    /** The ODC whose feeder cable the JB sits on (create), or null (edit). */
    odc: { id: number; name: string } | null;
    /** The JB being edited; null means create. */
    jointBox: JointBoxEntry | null;
    config: JointBoxConfig;
    /**
     * JBs already on the map. One physical JB can splice the cables of
     * several ODCs (same cable, a different core color each), so a new JB can
     * copy one's code, name, cable and location.
     */
    existingJointBoxes?: JointBoxEntry[];
}>();

const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ saved: [] }>();

const NO_COLOR = 'none';

const http = useHttp({
    odc_id: 0,
    code: '',
    name: '',
    core_count: '12',
    cable_color: NO_COLOR,
    core_colors: [] as string[],
    latitude: '',
    longitude: '',
    notes: '',
});

const isEdit = computed(() => props.jointBox !== null);

const NEW_LOCATION = 'new';
const sameLocationAs = ref(NEW_LOCATION);

/** One entry per physical JB (same code), for the "same location" picker. */
const jointBoxLocations = computed(() => {
    const byCode = new Map<string, JointBoxEntry>();

    for (const jb of props.existingJointBoxes ?? []) {
        if (!byCode.has(jb.code)) {
            byCode.set(jb.code, jb);
        }
    }

    return [...byCode.values()];
});

watch(sameLocationAs, (code) => {
    const source = jointBoxLocations.value.find((jb) => jb.code === code);

    if (!source) {
        return;
    }

    http.code = source.code;
    http.name = source.name;
    http.core_count = String(source.core_count);
    http.cable_color = source.cable_color ?? NO_COLOR;
    http.latitude = source.latitude != null ? String(source.latitude) : '';
    http.longitude = source.longitude != null ? String(source.longitude) : '';
});

watch(open, (isOpen) => {
    if (!isOpen) {
        return;
    }

    http.clearErrors();
    sameLocationAs.value = NEW_LOCATION;

    const jb = props.jointBox;

    http.defaults({
        odc_id: props.odc?.id ?? 0,
        code: jb?.code ?? '',
        name: jb?.name ?? '',
        core_count: String(jb?.core_count ?? 12),
        cable_color: jb?.cable_color ?? NO_COLOR,
        core_colors: [...(jb?.core_colors ?? [])],
        latitude: jb?.latitude != null ? String(jb.latitude) : '',
        longitude: jb?.longitude != null ? String(jb.longitude) : '',
        notes: jb?.notes ?? '',
    });
    http.reset();
});

function toggleCoreColor(key: string) {
    http.core_colors = http.core_colors.includes(key)
        ? http.core_colors.filter((color) => color !== key)
        : [...http.core_colors, key];
}

function swatchStyle(key: string): Record<string, string> {
    return { backgroundColor: props.config.fiberColors[key]?.hex ?? '#999' };
}

function submit() {
    http.transform((data) => ({
        ...(props.jointBox ? {} : { odc_id: data.odc_id }),
        code: data.code,
        name: data.name,
        core_count: Number(data.core_count),
        cable_color: data.cable_color === NO_COLOR ? null : data.cable_color,
        core_colors: data.core_colors.length > 0 ? data.core_colors : null,
        latitude: data.latitude === '' ? null : Number(data.latitude),
        longitude: data.longitude === '' ? null : Number(data.longitude),
        notes: data.notes === '' ? null : data.notes,
    }));

    const options = {
        onSuccess: () => {
            open.value = false;
            emit('saved');
        },
    };

    const request = props.jointBox
        ? http.put(
              JointBoxController.update.url({ jointBox: props.jointBox.id }),
              options,
          )
        : http.post(JointBoxController.store.url(), options);

    request.catch(() => {
        // Validation errors are shown inline from http.errors.
    });
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-lg">
            <DialogHeader>
                <DialogTitle>
                    {{ isEdit ? 'Edit JB' : 'Tambah JB' }}
                </DialogTitle>
                <DialogDescription v-if="!isEdit && odc">
                    Joint box di kabel yang masuk ke {{ odc.name }}.
                </DialogDescription>
            </DialogHeader>

            <form class="space-y-4" @submit.prevent="submit">
                <p v-if="http.errors.odc_id" class="text-sm text-destructive">
                    {{ http.errors.odc_id }}
                </p>

                <div
                    v-if="!isEdit && jointBoxLocations.length > 0"
                    class="grid gap-2"
                >
                    <Label for="jb-same-location">Lokasi JB</Label>
                    <Select v-model="sameLocationAs">
                        <SelectTrigger id="jb-same-location" class="w-full">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem :value="NEW_LOCATION">
                                JB baru
                            </SelectItem>
                            <SelectItem
                                v-for="jb in jointBoxLocations"
                                :key="jb.code"
                                :value="jb.code"
                            >
                                Sama dengan {{ jb.code }} · {{ jb.name }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                    <p class="text-xs text-muted-foreground">
                        Satu JB bisa menyambung kabel ke beberapa ODC (satu
                        kabel, beda warna core). Pilih JB yang sudah ada supaya
                        kode, nama, kabel, dan lokasinya sama; tinggal pilih
                        warna core untuk ODC ini.
                    </p>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div class="grid gap-2">
                        <Label for="jb-code">Kode</Label>
                        <Input
                            id="jb-code"
                            v-model="http.code"
                            required
                            maxlength="50"
                            placeholder="mis. JB-001"
                        />
                        <p
                            v-if="http.errors.code"
                            class="text-xs text-destructive"
                        >
                            {{ http.errors.code }}
                        </p>
                    </div>
                    <div class="grid gap-2">
                        <Label for="jb-name">Nama</Label>
                        <Input
                            id="jb-name"
                            v-model="http.name"
                            required
                            maxlength="255"
                        />
                        <p
                            v-if="http.errors.name"
                            class="text-xs text-destructive"
                        >
                            {{ http.errors.name }}
                        </p>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div class="grid gap-2">
                        <Label for="jb-cores">Kapasitas kabel</Label>
                        <Select v-model="http.core_count">
                            <SelectTrigger id="jb-cores" class="w-full">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="count in config.coreCounts"
                                    :key="count"
                                    :value="String(count)"
                                >
                                    {{ count }} core
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <p
                            v-if="http.errors.core_count"
                            class="text-xs text-destructive"
                        >
                            {{ http.errors.core_count }}
                        </p>
                    </div>
                    <div class="grid gap-2">
                        <Label for="jb-cable-color">Warna kabel</Label>
                        <Select v-model="http.cable_color">
                            <SelectTrigger id="jb-cable-color" class="w-full">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem :value="NO_COLOR">
                                    Tidak dicatat
                                </SelectItem>
                                <SelectItem
                                    v-for="(color, key) in config.fiberColors"
                                    :key="key"
                                    :value="String(key)"
                                >
                                    {{ color.label }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <p
                            v-if="http.errors.cable_color"
                            class="text-xs text-destructive"
                        >
                            {{ http.errors.cable_color }}
                        </p>
                    </div>
                </div>

                <div class="grid gap-2">
                    <Label>Warna core yang disambung</Label>
                    <div class="flex flex-wrap gap-2">
                        <button
                            v-for="(color, key) in config.fiberColors"
                            :key="key"
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs transition-colors"
                            :class="
                                http.core_colors.includes(String(key))
                                    ? 'border-primary bg-primary/10 font-medium'
                                    : 'text-muted-foreground hover:bg-muted'
                            "
                            :aria-pressed="
                                http.core_colors.includes(String(key))
                            "
                            @click="toggleCoreColor(String(key))"
                        >
                            <span
                                class="inline-block size-3 rounded-full ring-1 ring-border"
                                :style="swatchStyle(String(key))"
                            ></span>
                            {{ color.label }}
                        </button>
                    </div>
                    <p class="text-xs text-muted-foreground">
                        Kode warna serat optik standar, supaya sambungan mudah
                        dilacak saat troubleshooting.
                    </p>
                    <p
                        v-if="http.errors.core_colors"
                        class="text-xs text-destructive"
                    >
                        {{ http.errors.core_colors }}
                    </p>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div class="grid gap-2">
                        <Label for="jb-lat">Latitude (opsional)</Label>
                        <Input
                            id="jb-lat"
                            v-model="http.latitude"
                            type="number"
                            step="any"
                        />
                        <p
                            v-if="http.errors.latitude"
                            class="text-xs text-destructive"
                        >
                            {{ http.errors.latitude }}
                        </p>
                    </div>
                    <div class="grid gap-2">
                        <Label for="jb-lng">Longitude (opsional)</Label>
                        <Input
                            id="jb-lng"
                            v-model="http.longitude"
                            type="number"
                            step="any"
                        />
                        <p
                            v-if="http.errors.longitude"
                            class="text-xs text-destructive"
                        >
                            {{ http.errors.longitude }}
                        </p>
                    </div>
                </div>

                <div class="grid gap-2">
                    <Label for="jb-notes">Catatan</Label>
                    <textarea
                        id="jb-notes"
                        v-model="http.notes"
                        rows="2"
                        placeholder="mis. di tiang depan masjid, core biru-jingga disambung"
                        class="flex w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm"
                    ></textarea>
                </div>

                <DialogFooter>
                    <DialogClose as-child>
                        <Button variant="secondary" type="button">Batal</Button>
                    </DialogClose>
                    <Button type="submit" :disabled="http.processing">
                        <Spinner v-if="http.processing" />
                        Simpan
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
