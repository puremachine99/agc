<script setup lang="ts">
import { computed } from 'vue';
import { Badge } from '@/components/ui/badge';
import type { Envelope } from '@/lib/genieacs';

const props = defineProps<{ response: Envelope | null }>();

const pretty = computed(() => {
    const body = props.response?.body;

    if (body === undefined || body === '') {
        return '(kosong)';
    }

    return typeof body === 'string' ? body : JSON.stringify(body, null, 2);
});

const meaning = computed(() => {
    switch (props.response?.status) {
        case 200:
            return 'Berhasil dijalankan';
        case 202:
            return 'Diantrekan, jalan di inform berikutnya';
        case 0:
            return 'Tidak tersambung ke GenieACS';
        default:
            return null;
    }
});
</script>

<template>
    <div v-if="response" class="flex flex-col gap-2 rounded-lg border p-3">
        <div class="flex flex-wrap items-center gap-2 text-sm">
            <Badge :variant="response.ok ? 'default' : 'destructive'">
                {{ response.status || 'ERR' }}
            </Badge>
            <span v-if="meaning" class="text-muted-foreground">
                {{ meaning }}
            </span>
            <code class="min-w-0 flex-1 truncate text-xs text-muted-foreground">
                {{ response.method }} {{ response.url }}
            </code>
        </div>
        <pre
            class="max-h-80 overflow-auto rounded-md bg-muted p-3 text-xs break-all whitespace-pre-wrap"
            >{{ pretty }}</pre>
    </div>
    <p v-else class="text-sm text-muted-foreground">
        Jawaban GenieACS dari aksi terakhir tampil di sini.
    </p>
</template>
