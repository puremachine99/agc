<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import SearchableSelect from '@/components/SearchableSelect.vue';
import type { SearchableOption } from '@/components/SearchableSelect.vue';
import { Label } from '@/components/ui/label';
import {
    districts as districtsRoute,
    provinces as provincesRoute,
    regencies as regenciesRoute,
    villages as villagesRoute,
} from '@/routes/regions';

type RegionOption = { id: string; name: string };
type Level = 'province' | 'city' | 'district' | 'village';

/**
 * Cascading provinsi → kota/kabupaten → kecamatan → desa/kelurahan picker.
 * The client record stores the region *names*, so that's what the models
 * and the hidden form inputs carry; the BPS codes only drive the cascade.
 */
const province = defineModel<string>('province', { default: '' });
const city = defineModel<string>('city', { default: '' });
const district = defineModel<string>('district', { default: '' });
const village = defineModel<string>('village', { default: '' });

defineProps<{
    errors?: Partial<Record<Level, string>>;
}>();

const responseCache = new Map<string, Promise<RegionOption[]>>();

function fetchOptions(url: string): Promise<RegionOption[]> {
    if (!responseCache.has(url)) {
        // `no-cache` revalidates with the server instead of trusting an old
        // browser copy (e.g. an empty list cached before regions were seeded).
        const request = fetch(url, {
            cache: 'no-cache',
            credentials: 'same-origin',
            headers: { Accept: 'application/json' },
        })
            .then((response) => (response.ok ? response.json() : []))
            .catch(() => [])
            .then((options: RegionOption[]) => {
                // Don't remember failures or empty lists; try again next time.
                if (options.length === 0) {
                    responseCache.delete(url);
                }

                return options;
            });

        responseCache.set(url, request);
    }

    return responseCache.get(url)!;
}

const provinceOptions = ref<RegionOption[]>([]);
const cityOptions = ref<RegionOption[]>([]);
const districtOptions = ref<RegionOption[]>([]);
const villageOptions = ref<RegionOption[]>([]);

const provinceId = ref('');
const cityId = ref('');
const districtId = ref('');
const villageId = ref('');

/** A saved name that doesn't match any option (old free-text data). */
const unmatched = ref<Partial<Record<Level, string>>>({});

function findByName(
    options: RegionOption[],
    name: string,
): RegionOption | undefined {
    const needle = name.trim().toLowerCase();

    return options.find((option) => option.name.toLowerCase() === needle);
}

const loading = ref<Record<Level, boolean>>({
    province: false,
    city: false,
    district: false,
    village: false,
});

async function load(level: Level, url: string | null): Promise<RegionOption[]> {
    if (!url) {
        return [];
    }

    loading.value[level] = true;

    try {
        return await fetchOptions(url);
    } finally {
        loading.value[level] = false;
    }
}

async function loadCities(id: string) {
    cityOptions.value = await load('city', id ? regenciesRoute.url(id) : null);
}

async function loadDistricts(id: string) {
    districtOptions.value = await load(
        'district',
        id ? districtsRoute.url(id) : null,
    );
}

async function loadVillages(id: string) {
    villageOptions.value = await load(
        'village',
        id ? villagesRoute.url(id) : null,
    );
}

/**
 * Walk down the saved names, selecting each level's option and loading the
 * next level, stopping at the first name that isn't a known region.
 */
async function selectSavedNames() {
    provinceOptions.value = await load('province', provincesRoute.url());

    const steps: {
        level: Level;
        name: string;
        options: () => RegionOption[];
        id: typeof provinceId;
        loadNext?: (id: string) => Promise<void>;
    }[] = [
        {
            level: 'province',
            name: province.value,
            options: () => provinceOptions.value,
            id: provinceId,
            loadNext: loadCities,
        },
        {
            level: 'city',
            name: city.value,
            options: () => cityOptions.value,
            id: cityId,
            loadNext: loadDistricts,
        },
        {
            level: 'district',
            name: district.value,
            options: () => districtOptions.value,
            id: districtId,
            loadNext: loadVillages,
        },
        {
            level: 'village',
            name: village.value,
            options: () => villageOptions.value,
            id: villageId,
        },
    ];

    for (const step of steps) {
        if (!step.name) {
            return;
        }

        const match = findByName(step.options(), step.name);

        if (!match) {
            unmatched.value[step.level] = step.name;

            return;
        }

        step.id.value = match.id;
        await step.loadNext?.(match.id);
    }
}

onMounted(selectSavedNames);

function nameOf(options: RegionOption[], id: string): string {
    return options.find((option) => option.id === id)?.name ?? '';
}

async function onProvinceChange(id: string) {
    provinceId.value = id;
    province.value = nameOf(provinceOptions.value, id);
    cityId.value = districtId.value = villageId.value = '';
    city.value = district.value = village.value = '';
    districtOptions.value = villageOptions.value = [];
    unmatched.value = {};
    await loadCities(id);
}

async function onCityChange(id: string) {
    cityId.value = id;
    city.value = nameOf(cityOptions.value, id);
    districtId.value = villageId.value = '';
    district.value = village.value = '';
    villageOptions.value = [];
    unmatched.value = {};
    await loadDistricts(id);
}

async function onDistrictChange(id: string) {
    districtId.value = id;
    district.value = nameOf(districtOptions.value, id);
    villageId.value = '';
    village.value = '';
    unmatched.value = {};
    await loadVillages(id);
}

function onVillageChange(id: string) {
    villageId.value = id;
    village.value = nameOf(villageOptions.value, id);
    unmatched.value = {};
}

function toOptions(options: RegionOption[]): SearchableOption[] {
    return options.map((option) => ({ value: option.id, label: option.name }));
}

const fields = [
    {
        level: 'province' as const,
        label: 'Provinsi',
        placeholder: 'Pilih provinsi',
        name: 'province',
        id: provinceId,
        model: province,
        options: provinceOptions,
        disabled: computed(() => false),
        onChange: onProvinceChange,
    },
    {
        level: 'city' as const,
        label: 'Kota/Kabupaten',
        placeholder: 'Pilih kota/kabupaten',
        name: 'city',
        id: cityId,
        model: city,
        options: cityOptions,
        disabled: computed(() => !provinceId.value),
        onChange: onCityChange,
    },
    {
        level: 'district' as const,
        label: 'Kecamatan',
        placeholder: 'Pilih kecamatan',
        name: 'district',
        id: districtId,
        model: district,
        options: districtOptions,
        disabled: computed(() => !cityId.value),
        onChange: onDistrictChange,
    },
    {
        level: 'village' as const,
        label: 'Desa/Kelurahan',
        placeholder: 'Pilih desa/kelurahan',
        name: 'village',
        id: villageId,
        model: village,
        options: villageOptions,
        disabled: computed(() => !districtId.value),
        onChange: onVillageChange,
    },
];
</script>

<template>
    <div class="grid gap-4 sm:grid-cols-2">
        <div v-for="field in fields" :key="field.level" class="grid gap-2">
            <Label>{{ field.label }}</Label>
            <SearchableSelect
                :model-value="field.id.value"
                :options="toOptions(field.options.value)"
                :placeholder="field.placeholder"
                :search-placeholder="`Cari ${field.label.toLowerCase()}…`"
                :disabled="field.disabled.value"
                :loading="loading[field.level]"
                @update:model-value="field.onChange"
            />
            <p
                v-if="unmatched[field.level]"
                class="text-xs text-muted-foreground"
            >
                Tersimpan: {{ unmatched[field.level] }} — pilih ulang
            </p>
            <input
                type="hidden"
                :name="field.name"
                :value="field.model.value"
            />
            <InputError :message="errors?.[field.level]" />
        </div>
    </div>
</template>
