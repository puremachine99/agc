<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { CalendarX2, ChevronLeft, ChevronRight, MapPin } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import type {
    Schedule,
    ScheduleEvent,
    WorkOrderType,
} from '@/components/dashboard/types';
import {
    workOrderStatusLabel,
    workOrderTypeLabel,
} from '@/components/dashboard/types';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { dashboard } from '@/routes';
import { index as workOrdersIndex } from '@/routes/teknisi/work-orders';

const props = defineProps<{
    schedule: Schedule;
}>();

const WEEKDAYS = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];
const MAX_CHIPS = 3;
const ALL_TEKNISI = 'all';

/** Colour per job type; the type is also written out, never colour alone. */
const typeTone: Record<WorkOrderType, { chip: string; dot: string }> = {
    maintenance: {
        chip: 'border-l-[#2a78d6] bg-[#2a78d6]/10 dark:border-l-[#3987e5]',
        dot: 'bg-[#2a78d6] dark:bg-[#3987e5]',
    },
    psb: {
        chip: 'border-l-[#1f9d6b] bg-[#1f9d6b]/10 dark:border-l-[#2bb07c]',
        dot: 'bg-[#1f9d6b] dark:bg-[#2bb07c]',
    },
    jaringan: {
        chip: 'border-l-[#d9a21b] bg-[#d9a21b]/10 dark:border-l-[#e5b23a]',
        dot: 'bg-[#d9a21b] dark:bg-[#e5b23a]',
    },
};

const teknisiFilter = ref(ALL_TEKNISI);
const isLoading = ref(false);

const monthStart = computed(() => {
    const [year, month] = props.schedule.month.split('-').map(Number);

    return new Date(year, month - 1, 1);
});

const monthLabel = computed(() =>
    new Intl.DateTimeFormat('id-ID', { month: 'long', year: 'numeric' }).format(
        monthStart.value,
    ),
);

function dateKey(date: Date): string {
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');

    return `${date.getFullYear()}-${month}-${day}`;
}

const todayKey = dateKey(new Date());

const visibleEvents = computed(() =>
    teknisiFilter.value === ALL_TEKNISI
        ? props.schedule.events
        : props.schedule.events.filter((event) =>
              event.teknisi.some(
                  (teknisi) => String(teknisi.id) === teknisiFilter.value,
              ),
          ),
);

const eventsByDay = computed(() => {
    const byDay = new Map<string, ScheduleEvent[]>();

    for (const event of visibleEvents.value) {
        const key = dateKey(new Date(event.scheduled_at));
        byDay.set(key, [...(byDay.get(key) ?? []), event]);
    }

    return byDay;
});

/** Whole weeks, Monday first, padded with the neighbouring months' days. */
const days = computed(() => {
    const first = monthStart.value;
    const offset = (first.getDay() + 6) % 7;
    const start = new Date(first.getFullYear(), first.getMonth(), 1 - offset);
    const lastDay = new Date(first.getFullYear(), first.getMonth() + 1, 0);
    const cells = Math.ceil((offset + lastDay.getDate()) / 7) * 7;

    return Array.from({ length: cells }, (_, index) => {
        const date = new Date(
            start.getFullYear(),
            start.getMonth(),
            start.getDate() + index,
        );
        const key = dateKey(date);

        return {
            key,
            day: date.getDate(),
            inMonth: date.getMonth() === first.getMonth(),
            isToday: key === todayKey,
            events: eventsByDay.value.get(key) ?? [],
        };
    });
});

const selectedDay = ref<string | null>(null);

/** Today when it is in the shown month, else the first day with a job. */
function defaultDay(): string | null {
    if (todayKey.startsWith(props.schedule.month)) {
        return todayKey;
    }

    return (
        days.value.find((day) => day.inMonth && day.events.length > 0)?.key ??
        null
    );
}

watch(
    () => props.schedule.month,
    () => {
        selectedDay.value = defaultDay();
    },
    { immediate: true },
);

const selectedEvents = computed(() =>
    selectedDay.value ? (eventsByDay.value.get(selectedDay.value) ?? []) : [],
);

const selectedLabel = computed(() => {
    if (!selectedDay.value) {
        return 'Pilih tanggal';
    }

    const [year, month, day] = selectedDay.value.split('-').map(Number);

    return new Intl.DateTimeFormat('id-ID', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
    }).format(new Date(year, month - 1, day));
});

const monthCount = computed(() => visibleEvents.value.length);

function shiftMonth(step: number) {
    const target = new Date(
        monthStart.value.getFullYear(),
        monthStart.value.getMonth() + step,
        1,
    );
    goToMonth(dateKey(target).slice(0, 7));
}

function goToMonth(month: string) {
    router.get(
        dashboard().url,
        { schedule: month },
        {
            only: ['schedule'],
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onStart: () => (isLoading.value = true),
            onFinish: () => (isLoading.value = false),
        },
    );
}

const isCurrentMonth = computed(() =>
    todayKey.startsWith(props.schedule.month),
);

function timeLabel(date: string): string {
    return new Intl.DateTimeFormat('id-ID', { timeStyle: 'short' }).format(
        new Date(date),
    );
}

function teknisiNames(event: ScheduleEvent): string {
    return event.teknisi.length > 0
        ? event.teknisi.map((teknisi) => teknisi.name).join(' & ')
        : 'Belum ada teknisi';
}

function eventTitle(event: ScheduleEvent): string {
    return event.client?.name ?? 'Pekerjaan jaringan';
}
</script>

<template>
    <div class="grid grid-cols-1 gap-4 xl:grid-cols-3">
        <div
            class="rounded-xl border border-sidebar-border/70 bg-card xl:col-span-2 dark:border-sidebar-border"
            :class="{ 'opacity-60 transition-opacity': isLoading }"
        >
            <div
                class="flex flex-wrap items-center justify-between gap-2 border-b border-sidebar-border/70 p-3 dark:border-sidebar-border"
            >
                <div class="flex items-center gap-1">
                    <Button
                        variant="ghost"
                        size="icon-sm"
                        aria-label="Bulan sebelumnya"
                        @click="shiftMonth(-1)"
                    >
                        <ChevronLeft class="size-4" />
                    </Button>
                    <h3
                        class="min-w-36 text-center text-sm font-medium capitalize"
                    >
                        {{ monthLabel }}
                    </h3>
                    <Button
                        variant="ghost"
                        size="icon-sm"
                        aria-label="Bulan berikutnya"
                        @click="shiftMonth(1)"
                    >
                        <ChevronRight class="size-4" />
                    </Button>
                    <Button
                        v-if="!isCurrentMonth"
                        variant="outline"
                        size="sm"
                        @click="goToMonth(todayKey.slice(0, 7))"
                    >
                        Bulan ini
                    </Button>
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    <span class="text-xs text-muted-foreground">
                        {{ monthCount }} jadwal
                    </span>
                    <Select
                        v-if="schedule.teknisi_options.length > 0"
                        v-model="teknisiFilter"
                    >
                        <SelectTrigger class="h-8 w-40">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem :value="ALL_TEKNISI">
                                Semua teknisi
                            </SelectItem>
                            <SelectItem
                                v-for="teknisi in schedule.teknisi_options"
                                :key="teknisi.id"
                                :value="String(teknisi.id)"
                            >
                                {{ teknisi.name }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </div>
            </div>

            <div class="grid grid-cols-7 text-center text-xs">
                <div
                    v-for="weekday in WEEKDAYS"
                    :key="weekday"
                    class="py-2 font-medium text-muted-foreground"
                >
                    {{ weekday }}
                </div>
            </div>
            <div
                class="grid grid-cols-7 border-t border-sidebar-border/70 dark:border-sidebar-border"
            >
                <button
                    v-for="day in days"
                    :key="day.key"
                    type="button"
                    class="flex min-h-14 flex-col gap-1 border-r border-b border-sidebar-border/70 p-1 text-left transition-colors last:border-r-0 hover:bg-muted/50 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none sm:min-h-24 sm:p-1.5 dark:border-sidebar-border [&:nth-child(7n)]:border-r-0"
                    :class="[
                        day.inMonth ? '' : 'bg-muted/30 text-muted-foreground',
                        selectedDay === day.key
                            ? 'bg-primary/5 ring-2 ring-primary ring-inset'
                            : '',
                    ]"
                    :aria-label="`${day.day}, ${day.events.length} jadwal`"
                    :aria-pressed="selectedDay === day.key"
                    @click="selectedDay = day.key"
                >
                    <span
                        class="flex size-6 items-center justify-center rounded-full text-xs tabular-nums"
                        :class="
                            day.isToday
                                ? 'bg-primary font-semibold text-primary-foreground'
                                : ''
                        "
                    >
                        {{ day.day }}
                    </span>

                    <div class="flex flex-wrap gap-0.5 sm:hidden">
                        <span
                            v-for="event in day.events.slice(0, 4)"
                            :key="event.id"
                            class="size-1.5 rounded-full"
                            :class="typeTone[event.type].dot"
                        />
                    </div>

                    <div class="hidden w-full flex-col gap-0.5 sm:flex">
                        <span
                            v-for="event in day.events.slice(0, MAX_CHIPS)"
                            :key="event.id"
                            class="truncate rounded-sm border-l-2 px-1 py-0.5 text-[11px] leading-tight"
                            :class="[
                                typeTone[event.type].chip,
                                event.status === 'completed'
                                    ? 'text-muted-foreground line-through'
                                    : '',
                            ]"
                        >
                            {{ timeLabel(event.scheduled_at) }}
                            {{ eventTitle(event) }}
                        </span>
                        <span
                            v-if="day.events.length > MAX_CHIPS"
                            class="px-1 text-[11px] text-muted-foreground"
                        >
                            +{{ day.events.length - MAX_CHIPS }} lagi
                        </span>
                    </div>
                </button>
            </div>

            <div
                class="flex flex-wrap items-center gap-4 p-3 text-xs text-muted-foreground"
            >
                <span
                    v-for="(tone, type) in typeTone"
                    :key="type"
                    class="flex items-center gap-1.5"
                >
                    <span class="size-2.5 rounded-sm" :class="tone.dot" />
                    {{ workOrderTypeLabel[type] }}
                </span>
                <span class="flex items-center gap-1.5">
                    <span class="line-through">Coret</span> = selesai
                </span>
            </div>
        </div>

        <div class="flex flex-col gap-4">
            <div
                class="rounded-xl border border-sidebar-border/70 bg-card dark:border-sidebar-border"
            >
                <h3
                    class="border-b border-sidebar-border/70 px-4 py-3 text-sm font-medium capitalize dark:border-sidebar-border"
                >
                    {{ selectedLabel }}
                </h3>
                <p
                    v-if="selectedEvents.length === 0"
                    class="flex items-center gap-2 px-4 py-6 text-sm text-muted-foreground"
                >
                    <CalendarX2 class="size-4" />
                    Tidak ada jadwal di tanggal ini.
                </p>
                <ul
                    v-else
                    class="divide-y divide-sidebar-border/70 dark:divide-sidebar-border"
                >
                    <li v-for="event in selectedEvents" :key="event.id">
                        <Link
                            :href="workOrdersIndex()"
                            class="flex gap-3 px-4 py-3 text-sm transition-colors hover:bg-muted/50"
                        >
                            <span
                                class="w-11 shrink-0 font-medium tabular-nums"
                            >
                                {{ timeLabel(event.scheduled_at) }}
                            </span>
                            <div class="min-w-0 flex-1">
                                <p class="truncate font-medium">
                                    {{ eventTitle(event) }}
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    {{ teknisiNames(event) }}
                                </p>
                                <p
                                    v-if="event.client?.village"
                                    class="flex items-center gap-1 text-xs text-muted-foreground"
                                >
                                    <MapPin class="size-3" />
                                    {{ event.client.village }}
                                </p>
                                <div class="mt-1.5 flex flex-wrap gap-1.5">
                                    <Badge variant="outline" class="gap-1.5">
                                        <span
                                            class="size-2 rounded-full"
                                            :class="typeTone[event.type].dot"
                                        />
                                        {{ workOrderTypeLabel[event.type] }}
                                    </Badge>
                                    <Badge
                                        :variant="
                                            event.status === 'completed'
                                                ? 'secondary'
                                                : event.status ===
                                                    'awaiting_approval'
                                                  ? 'outline'
                                                  : 'default'
                                        "
                                    >
                                        {{ workOrderStatusLabel[event.status] }}
                                    </Badge>
                                </div>
                            </div>
                        </Link>
                    </li>
                </ul>
            </div>

            <div
                v-if="schedule.unscheduled_count > 0"
                class="rounded-xl border border-dashed border-sidebar-border bg-card"
            >
                <h3
                    class="flex items-center justify-between border-b border-dashed border-sidebar-border px-4 py-3 text-sm font-medium"
                >
                    Belum dijadwalkan
                    <Badge variant="secondary">{{
                        schedule.unscheduled_count
                    }}</Badge>
                </h3>
                <ul class="divide-y divide-dashed divide-sidebar-border">
                    <li v-for="job in schedule.unscheduled" :key="job.id">
                        <Link
                            :href="workOrdersIndex()"
                            class="flex items-center justify-between gap-3 px-4 py-2.5 text-sm transition-colors hover:bg-muted/50"
                        >
                            <div class="min-w-0">
                                <p class="truncate font-medium">
                                    {{
                                        job.client?.name ?? 'Pekerjaan jaringan'
                                    }}
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    {{ job.teknisi ?? 'Belum ada teknisi' }}
                                </p>
                            </div>
                            <Badge variant="outline">
                                {{ workOrderTypeLabel[job.type] }}
                            </Badge>
                        </Link>
                    </li>
                </ul>
            </div>
        </div>
    </div>
</template>
