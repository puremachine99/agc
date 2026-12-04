<script setup lang="ts">
import type { SplitterOutputRole, SplitterPower } from '@/lib/splitterChain';

defineProps<{
    node: { splitter_powers: SplitterPower[] | null };
    outputRoleClass: (role: SplitterOutputRole) => string;
}>();
</script>

<template>
    <div class="space-y-1.5">
        <p v-if="!node.splitter_powers?.length" class="text-muted-foreground">
            -
        </p>
        <div
            v-for="splitter in node.splitter_powers ?? []"
            :key="splitter.key"
            class="text-xs"
        >
            <p>
                <span class="font-medium"
                    >{{ splitter.key }} · {{ splitter.ratio }}</span
                >
                <span class="text-muted-foreground">
                    · dari {{ splitter.from ?? 'input' }} · in
                    {{ splitter.input ?? '-' }}
                </span>
            </p>
            <div class="mt-0.5 flex flex-wrap gap-1">
                <span
                    v-for="output in splitter.outputs"
                    :key="output.output"
                    class="rounded px-1"
                    :class="outputRoleClass(output.role)"
                >
                    {{ output.output }}: {{ output.power ?? '-' }}
                </span>
            </div>
        </div>
    </div>
</template>
