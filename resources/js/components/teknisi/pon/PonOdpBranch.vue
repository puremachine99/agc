<script setup lang="ts">
import { formatDb } from './types';
import type { PonOdpNode } from './types';

defineProps<{
    node: PonOdpNode;
    /** The client on the job, highlighted among its neighbours. */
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
            <span>ODP {{ node.code }}</span>
            <span class="text-muted-foreground">{{ node.name }}</span>
            <span v-if="node.output_db !== null" class="text-muted-foreground">
                {{ formatDb(node.output_db) }}
            </span>
        </div>

        <ul
            v-if="node.clients.length > 0"
            class="mt-1 flex flex-wrap gap-1 pl-4"
        >
            <li
                v-for="client in node.clients"
                :key="client.id"
                class="rounded-full border px-2 py-0.5 text-xs"
                :class="
                    client.id === clientId
                        ? 'border-destructive bg-destructive/10 font-semibold text-destructive'
                        : client.status === 'active'
                          ? 'border-border'
                          : 'border-dashed border-border text-muted-foreground'
                "
            >
                {{ client.name }}
            </li>
        </ul>

        <ul v-if="node.children.length > 0" class="mt-1 space-y-1">
            <PonOdpBranch
                v-for="child in node.children"
                :key="child.id"
                :node="child"
                :client-id="clientId"
            />
        </ul>
    </li>
</template>
