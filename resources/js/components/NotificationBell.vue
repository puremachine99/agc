<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { Bell } from '@lucide/vue';
import { computed } from 'vue';
import NotificationController from '@/actions/App/Http/Controllers/NotificationController';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import type { NotificationItem } from '@/types';

const page = usePage();
const notifications = computed(() => page.props.notifications);
const unreadCount = computed(() => notifications.value?.unreadCount ?? 0);
const items = computed(() => notifications.value?.items ?? []);

function formatDate(value: string): string {
    return new Date(value).toLocaleDateString('id-ID', {
        day: 'numeric',
        month: 'short',
        hour: '2-digit',
        minute: '2-digit',
    });
}

function openNotification(notification: NotificationItem) {
    if (!notification.read_at) {
        router.patch(
            NotificationController.markRead.url(notification.id),
            {},
            { preserveScroll: true, preserveState: true },
        );
    }
}

function markAllRead() {
    router.post(
        NotificationController.markAllRead.url(),
        {},
        { preserveScroll: true, preserveState: true },
    );
}
</script>

<template>
    <DropdownMenu>
        <DropdownMenuTrigger as-child>
            <Button variant="ghost" size="icon" class="relative">
                <Bell class="size-5" />
                <Badge
                    v-if="unreadCount > 0"
                    variant="destructive"
                    class="absolute -top-1 -right-1 flex h-4 min-w-4 items-center justify-center rounded-full px-1 text-[10px]"
                >
                    {{ unreadCount > 9 ? '9+' : unreadCount }}
                </Badge>
            </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end" class="w-80">
            <div class="flex items-center justify-between px-2 py-1.5">
                <p class="text-sm font-medium">Notifikasi</p>
                <Button
                    v-if="unreadCount > 0"
                    variant="link"
                    size="sm"
                    class="h-auto p-0 text-xs"
                    @click="markAllRead"
                >
                    Tandai semua dibaca
                </Button>
            </div>

            <p
                v-if="items.length === 0"
                class="px-2 py-6 text-center text-sm text-muted-foreground"
            >
                Belum ada notifikasi.
            </p>

            <div v-else class="flex max-h-96 flex-col overflow-y-auto">
                <component
                    :is="notification.url ? Link : 'div'"
                    v-for="notification in items"
                    :key="notification.id"
                    :href="notification.url ?? undefined"
                    class="flex flex-col gap-0.5 rounded-md px-2 py-2 text-sm hover:bg-accent"
                    :class="{ 'bg-accent/40': !notification.read_at }"
                    @click="openNotification(notification)"
                >
                    <div class="flex items-center gap-2">
                        <span
                            v-if="!notification.read_at"
                            class="size-1.5 shrink-0 rounded-full bg-primary"
                        />
                        <p class="font-medium">{{ notification.title }}</p>
                    </div>
                    <p class="text-xs text-muted-foreground">
                        {{ notification.message }}
                    </p>
                    <p class="text-[11px] text-muted-foreground">
                        {{ formatDate(notification.created_at) }}
                    </p>
                </component>
            </div>
        </DropdownMenuContent>
    </DropdownMenu>
</template>
