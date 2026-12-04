<script setup lang="ts">
defineProps<{
    /** A cancellation for this payment already waits on an admin. */
    isRequested: boolean;
}>();

const emit = defineEmits<{
    request: [];
}>();
</script>

<template>
    <span
        v-if="isRequested"
        class="text-[11px] whitespace-nowrap text-amber-700 dark:text-amber-400"
    >
        Diajukan batal
    </span>
    <button
        v-else
        type="button"
        class="text-[11px] whitespace-nowrap text-muted-foreground underline-offset-2 hover:text-destructive hover:underline"
        @click.stop="emit('request')"
    >
        Ajukan batal
    </button>
</template>
