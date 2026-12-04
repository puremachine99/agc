<script setup lang="ts">
import type { Component } from 'vue';

defineProps<{
    title: string;
    icon: Component;
    description?: string;
}>();
</script>

<template>
    <section class="flex flex-col gap-4">
        <div class="flex flex-wrap items-end justify-between gap-2">
            <div class="flex items-center gap-2.5">
                <span
                    class="flex size-8 items-center justify-center rounded-lg bg-muted text-muted-foreground"
                >
                    <component :is="icon" class="size-4" />
                </span>
                <div>
                    <h2 class="text-base font-semibold tracking-tight">
                        {{ title }}
                    </h2>
                    <p v-if="description" class="text-xs text-muted-foreground">
                        {{ description }}
                    </p>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <slot name="actions" />
            </div>
        </div>
        <slot />
    </section>
</template>
