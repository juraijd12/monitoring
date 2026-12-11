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
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { confirmState, settleConfirm } from '@/composables/useConfirm';

const confirmButton = ref<InstanceType<typeof Button> | null>(null);
const textInput = ref<InstanceType<typeof Input> | null>(null);

// Focus the text field when asking for text; otherwise the confirm button, so Enter confirms.
function focusFirst(event: Event): void {
    event.preventDefault();
    const target = confirmState.input ? textInput.value : confirmButton.value;
    (target?.$el as HTMLElement | undefined)?.focus();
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
            @open-auto-focus="focusFirst"
        >
            <form class="grid gap-4" @submit.prevent="settleConfirm(true)">
                <DialogHeader>
                    <DialogTitle>{{ confirmState.title }}</DialogTitle>
                    <DialogDescription v-if="confirmState.message">
                        {{ confirmState.message }}
                    </DialogDescription>
                </DialogHeader>
                <div v-if="confirmState.input" class="grid gap-2">
                    <Label for="confirm-dialog-input">
                        {{ confirmState.input.label }}
                    </Label>
                    <Input
                        id="confirm-dialog-input"
                        ref="textInput"
                        v-model="confirmState.input.value"
                        :placeholder="confirmState.input.placeholder"
                        :maxlength="confirmState.input.maxlength"
                        autocomplete="off"
                    />
                </div>
                <DialogFooter class="gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        @click="settleConfirm(false)"
                    >
                        {{ confirmState.cancelText }}
                    </Button>
                    <Button
                        ref="confirmButton"
                        type="submit"
                        :variant="
                            confirmState.danger ? 'destructive' : 'default'
                        "
                        :disabled="
                            !!confirmState.input &&
                            confirmState.input.value.trim() === ''
                        "
                    >
                        {{ confirmState.confirmText }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
