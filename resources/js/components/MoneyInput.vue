<script setup lang="ts">
import type { HTMLAttributes } from 'vue';
import { computed, nextTick, ref } from 'vue';
import { cn } from '@/lib/utils';

/**
 * A Rupiah amount field: shows "6.400.000" while typing, emits the plain
 * digits ("6400000"). It is a text field, not type="number", so the browser
 * never rejects an amount for not fitting a `step` (the old fields only
 * accepted 1, 1001, 2001… and forced an extra "1" on every expense).
 *
 * With `name`, a hidden input carries the plain digits, so <Form> posts the
 * number and not the formatted text.
 */
const props = withDefaults(
    defineProps<{
        modelValue?: string | number | null;
        name?: string;
        id?: string;
        placeholder?: string;
        required?: boolean;
        disabled?: boolean;
        class?: HTMLAttributes['class'];
    }>(),
    {
        modelValue: '',
        name: undefined,
        id: undefined,
        placeholder: '0',
        required: false,
        disabled: false,
        class: undefined,
    },
);

const emit = defineEmits<{ 'update:modelValue': [value: string] }>();

const input = ref<HTMLInputElement | null>(null);

function digitsOf(value: string | number | null | undefined): string {
    if (value === null || value === undefined || value === '') {
        return '';
    }

    // A number like 150000.00 from the server: keep the whole Rupiah only.
    const text = typeof value === 'number' ? String(Math.round(value)) : value;

    return text
        .replace(/[.,]\d{1,2}$/, '')
        .replace(/\D/g, '')
        .replace(/^0+(?=\d)/, '');
}

function group(digits: string): string {
    return digits.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
}

const digits = computed(() => digitsOf(props.modelValue));
const display = computed(() => group(digits.value));

function onInput(event: Event) {
    const field = event.target as HTMLInputElement;
    const caret = field.selectionStart ?? field.value.length;
    // Digits to the right of the caret stay to its right after regrouping.
    const digitsAfterCaret = field.value.slice(caret).replace(/\D/g, '').length;
    const next = field.value.replace(/\D/g, '').replace(/^0+(?=\d)/, '');

    emit('update:modelValue', next);

    nextTick(() => {
        const formatted = group(next);
        field.value = formatted;

        let position = formatted.length;
        let seen = 0;

        while (position > 0 && seen < digitsAfterCaret) {
            position--;

            if (/\d/.test(formatted[position])) {
                seen++;
            }
        }

        field.setSelectionRange(position, position);
    });
}

defineExpose({ focus: () => input.value?.focus() });
</script>

<template>
    <div class="relative">
        <span
            class="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-sm text-muted-foreground"
            aria-hidden="true"
        >
            Rp
        </span>
        <input
            :id="id"
            ref="input"
            type="text"
            inputmode="numeric"
            autocomplete="off"
            :value="display"
            :placeholder="placeholder"
            :required="required"
            :disabled="disabled"
            data-slot="input"
            :class="
                cn(
                    'h-9 w-full min-w-0 rounded-md border border-input bg-transparent py-1 pr-3 pl-9 text-base tabular-nums shadow-xs transition-[color,box-shadow] outline-none selection:bg-primary selection:text-primary-foreground placeholder:text-muted-foreground disabled:pointer-events-none disabled:cursor-not-allowed disabled:opacity-50 md:text-sm dark:bg-input/30',
                    'focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50',
                    'aria-invalid:border-destructive aria-invalid:ring-destructive/20 dark:aria-invalid:ring-destructive/40',
                    props.class,
                )
            "
            @input="onInput"
        />
        <input v-if="name" type="hidden" :name="name" :value="digits" />
    </div>
</template>
