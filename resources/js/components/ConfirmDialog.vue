<script setup lang="ts">
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { settleConfirm, useConfirmState } from '@/composables/useConfirm';

/**
 * The single dialog behind `confirmAction()`. Mounted once in the app
 * layout; pages never render it themselves.
 */
const state = useConfirmState();
</script>

<template>
    <Dialog
        :open="state.open"
        @update:open="(open) => !open && settleConfirm(false)"
    >
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>{{ state.options.title }}</DialogTitle>
                <DialogDescription v-if="state.options.description">
                    {{ state.options.description }}
                </DialogDescription>
            </DialogHeader>

            <DialogFooter>
                <Button
                    variant="secondary"
                    type="button"
                    @click="settleConfirm(false)"
                >
                    {{ state.options.cancelLabel }}
                </Button>
                <Button
                    :variant="
                        state.options.destructive ? 'destructive' : 'default'
                    "
                    type="button"
                    autofocus
                    @click="settleConfirm(true)"
                >
                    {{ state.options.confirmLabel }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
