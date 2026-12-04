<script setup lang="ts">
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

type PageSize = number | 'all';

const props = defineProps<{
    page: number;
    totalPages: number;
    pageSize: PageSize;
    pageSizeOptions: PageSize[];
    /** e.g. "Menampilkan 1-10 dari 14 data". */
    rangeLabel: string;
}>();

const emit = defineEmits<{
    (e: 'update:page', page: number): void;
    (e: 'update:pageSize', size: PageSize): void;
}>();

const pageSizeModel = computed({
    get: () => String(props.pageSize),
    set: (value: string) =>
        emit('update:pageSize', value === 'all' ? 'all' : Number(value)),
});

function goToPage(page: number) {
    emit('update:page', Math.min(Math.max(page, 1), props.totalPages));
}
</script>

<template>
    <div
        class="flex flex-col-reverse items-center justify-between gap-3 sm:flex-row"
    >
        <p class="text-xs text-muted-foreground">{{ rangeLabel }}</p>

        <div class="flex items-center gap-3">
            <div class="flex items-center gap-2">
                <span class="text-xs text-muted-foreground">Baris:</span>
                <Select v-model="pageSizeModel">
                    <SelectTrigger class="h-8 w-20">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem
                            v-for="option in pageSizeOptions"
                            :key="option"
                            :value="String(option)"
                        >
                            {{ option === 'all' ? 'Semua' : option }}
                        </SelectItem>
                    </SelectContent>
                </Select>
            </div>

            <div
                v-if="pageSize !== 'all' || totalPages > 1"
                class="flex items-center gap-1"
            >
                <Button
                    variant="outline"
                    size="icon-sm"
                    aria-label="Halaman sebelumnya"
                    :disabled="page <= 1"
                    @click="goToPage(page - 1)"
                >
                    <ChevronLeft class="size-4" />
                </Button>
                <span class="px-2 text-xs text-muted-foreground">
                    {{ page }} / {{ totalPages }}
                </span>
                <Button
                    variant="outline"
                    size="icon-sm"
                    aria-label="Halaman berikutnya"
                    :disabled="page >= totalPages"
                    @click="goToPage(page + 1)"
                >
                    <ChevronRight class="size-4" />
                </Button>
            </div>
        </div>
    </div>
</template>
