<script setup lang="ts">
import { ref } from 'vue';
import AppButton from './AppButton.vue';
import ModalDialog from './ModalDialog.vue';

// Asks for confirmation before an action that cannot be undone (wissen, versturen); focus starts on the safe choice
// (Annuleren).
const { confirmLabel = 'Doorgaan' } = defineProps<{
  open: boolean;
  title: string;
  confirmLabel?: string;
  danger?: boolean;
}>();

const emit = defineEmits<{ confirm: []; cancel: [] }>();

const cancelButton = ref<InstanceType<typeof AppButton> | null>(null);
const focusCancel = (): void => (cancelButton.value?.$el as HTMLElement | undefined)?.focus();
</script>

<template>
  <ModalDialog :open="open" :title="title" @opened="focusCancel" @cancel="emit('cancel')">
    <div class="confirm-dialog__body"><slot /></div>
    <div class="confirm-dialog__buttons">
      <AppButton ref="cancelButton" variant="secondary" @click="emit('cancel')">Annuleren</AppButton>
      <AppButton :variant="danger ? 'danger' : 'primary'" @click="emit('confirm')">{{ confirmLabel }}</AppButton>
    </div>
  </ModalDialog>
</template>

<style scoped>
.confirm-dialog__body {
  margin: 0.75rem 0 1.25rem;
}
.confirm-dialog__buttons {
  display: flex;
  justify-content: flex-end;
  gap: 0.5rem;
}
</style>
