<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { UserX } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { stop } from '@/routes/impersonate';

const page = usePage();
const isImpersonating = computed(() => page.props.auth.impersonating === true);

function stopImpersonating() {
    router.post(stop.url());
}
</script>

<template>
    <div
        v-if="isImpersonating"
        class="flex flex-wrap items-center justify-between gap-2 bg-amber-500 px-4 py-2 text-sm text-amber-950"
    >
        <span>
            Mode impersonate: Anda sedang login sebagai
            <strong>{{ page.props.auth.user.name }}</strong
            >.
        </span>
        <Button size="sm" variant="secondary" @click="stopImpersonating">
            <UserX class="size-4" />
            Kembali ke Admin
        </Button>
    </div>
</template>
