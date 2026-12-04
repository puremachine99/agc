<script setup lang="ts">
import { CalendarDays } from '@lucide/vue';
import { nextTick, ref, watch } from 'vue';
import { Input } from '@/components/ui/input';
import { formatDateId, parseDateId } from '@/lib/date';

/**
 * Date field shown and typed as dd/mm/yyyy regardless of browser locale.
 * The v-model and the submitted form value stay ISO yyyy-mm-dd.
 */
const props = defineProps<{
    id?: string;
    name?: string;
    required?: boolean;
}>();

const model = defineModel<string>({ default: '' });

const text = ref(formatDateId(model.value));
const invalid = ref(false);
const picker = ref<HTMLInputElement | null>(null);

watch(model, (value) => {
    if (parseDateId(text.value) !== value) {
        text.value = formatDateId(value);
        invalid.value = false;
    }
});

/** Auto-insert slashes while typing digits: 25112026 → 25/11/2026. */
async function onInput(value: string | number) {
    const digits = String(value).replace(/\D/g, '').slice(0, 8);
    // Let the field echo the raw keystroke first so the cleaned value below
    // always counts as a change and replaces any stray character.
    text.value = String(value);
    await nextTick();
    text.value = [digits.slice(0, 2), digits.slice(2, 4), digits.slice(4)]
        .filter(Boolean)
        .join('/');

    const parsed = parseDateId(text.value);
    invalid.value = digits.length === 8 && parsed === null;

    if (parsed) {
        model.value = parsed;
    } else if (text.value === '') {
        model.value = '';
    }
}

function onBlur() {
    if (text.value !== '' && parseDateId(text.value) === null) {
        invalid.value = true;
    }
}

function openPicker() {
    picker.value?.showPicker?.();
}

function onPick(event: Event) {
    model.value = (event.target as HTMLInputElement).value;
}
</script>

<template>
    <div class="relative">
        <Input
            :id="props.id"
            :model-value="text"
            inputmode="numeric"
            placeholder="dd/mm/yyyy"
            autocomplete="off"
            :required="props.required"
            :aria-invalid="invalid || undefined"
            class="pr-9"
            @update:model-value="onInput"
            @blur="onBlur"
        />
        <button
            type="button"
            class="absolute inset-y-0 right-0 flex w-9 items-center justify-center text-muted-foreground hover:text-foreground"
            aria-label="Pilih tanggal"
            @click="openPicker"
        >
            <CalendarDays class="size-4" />
        </button>
        <input
            ref="picker"
            type="date"
            tabindex="-1"
            aria-hidden="true"
            class="pointer-events-none absolute right-0 bottom-0 size-0 opacity-0"
            :value="model"
            @change="onPick"
        />
        <input
            v-if="props.name"
            type="hidden"
            :name="props.name"
            :value="model"
        />
        <p v-if="invalid" class="mt-1 text-xs text-destructive">
            Format tanggal: dd/mm/yyyy (mis. 25/11/2026).
        </p>
    </div>
</template>
