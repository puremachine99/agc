<script setup lang="ts">
import PonOdpBranch from './PonOdpBranch.vue';
import { formatDb } from './types';
import type { PonOdcNode } from './types';

defineProps<{
    node: PonOdcNode;
    clientId: number;
}>();
</script>

<template>
    <li class="relative pl-4">
        <span
            class="absolute top-0 left-0 h-full border-l"
            :class="node.on_path ? 'border-primary' : 'border-border'"
        ></span>
        <div
            class="inline-flex flex-wrap items-center gap-x-2 rounded-md border px-2 py-1 text-xs"
            :class="
                node.on_path
                    ? 'border-primary bg-primary/10 font-medium'
                    : 'border-border'
            "
        >
            <span>ODC {{ node.code }}</span>
            <span class="text-muted-foreground">{{ node.name }}</span>
            <span v-if="node.output_db !== null" class="text-muted-foreground">
                {{ formatDb(node.output_db) }}
            </span>
        </div>

        <ul class="mt-1 space-y-1">
            <PonOdpBranch
                v-for="odp in node.odps"
                :key="`odp-${odp.id}`"
                :node="odp"
                :client-id="clientId"
            />
            <PonOdcBranch
                v-for="child in node.children"
                :key="`odc-${child.id}`"
                :node="child"
                :client-id="clientId"
            />
        </ul>
    </li>
</template>
