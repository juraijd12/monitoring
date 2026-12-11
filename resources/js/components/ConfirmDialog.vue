<script setup lang="ts">
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { confirmState, settleConfirm } from '@/composables/useConfirm';

const confirmButton = ref<InstanceType<typeof Button> | null>(null);

// Enter confirms, like the browser dialog did.
function focusConfirm(event: Event): void {
    event.preventDefault();
    (confirmButton.value?.$el as HTMLElement | undefined)?.focus();
}
</script>

<template>
    <Dialog
        :open="confirmState.open"
        @update:open="(open) => open || settleConfirm(false)"
    >
        <DialogContent
            class="sm:max-w-md"
            :show-close-button="false"
            @open-auto-focus="focusConfirm"
        >
            <DialogHeader>
                <DialogTitle>{{ confirmState.title }}</DialogTitle>
                <DialogDescription v-if="confirmState.message">
                    {{ confirmState.message }}
                </DialogDescription>
            </DialogHeader>
            <DialogFooter class="gap-2">
                <Button variant="outline" @click="settleConfirm(false)">
                    {{ confirmState.cancelText }}
                </Button>
                <Button
                    ref="confirmButton"
                    :variant="confirmState.danger ? 'destructive' : 'default'"
                    @click="settleConfirm(true)"
                >
                    {{ confirmState.confirmText }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
