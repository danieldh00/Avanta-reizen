<script setup lang="ts">
import { nextTick, ref, useId, watch } from 'vue';
import AppButton from './AppButton.vue';

// Asks for confirmation before an action that cannot be undone (wissen, versturen). Uses the native modal <dialog>,
// which traps focus and closes on Escape (only the dialog, not the panel it sits in); focus starts on the safe choice (Annuleren).
const { open, confirmLabel = 'Doorgaan' } = defineProps<{
  open: boolean;
  title: string;
  confirmLabel?: string;
  danger?: boolean;
}>();

const emit = defineEmits<{ confirm: []; cancel: [] }>();

const dialog = ref<HTMLDialogElement | null>(null);
const cancelButton = ref<InstanceType<typeof AppButton> | null>(null);
const titleId = useId();

watch(
  () => open,
  async (isOpen) => {
    await nextTick();
    const element = dialog.value;
    if (!element) return;
    if (isOpen && !element.open) {
      // jsdom and very old browsers lack showModal; the open attribute still shows the dialog there.
      if (typeof element.showModal === 'function') element.showModal();
      else element.setAttribute('open', '');
      (cancelButton.value?.$el as HTMLElement | undefined)?.focus();
    } else if (!isOpen && element.open) {
      if (typeof element.close === 'function') element.close();
      else element.removeAttribute('open');
    }
  },
  { immediate: true },
);
</script>

<template>
  <dialog
    ref="dialog"
    class="confirm-dialog"
    :aria-labelledby="titleId"
    @cancel.prevent="emit('cancel')"
    @keydown.esc.stop
  >
    <h2 :id="titleId" class="confirm-dialog__title">{{ title }}</h2>
    <div class="confirm-dialog__body"><slot /></div>
    <div class="confirm-dialog__buttons">
      <AppButton ref="cancelButton" variant="secondary" @click="emit('cancel')">Annuleren</AppButton>
      <AppButton :variant="danger ? 'danger' : 'primary'" @click="emit('confirm')">{{ confirmLabel }}</AppButton>
    </div>
  </dialog>
</template>

<style scoped>
.confirm-dialog {
  width: min(28rem, calc(100vw - 1.5rem));
  padding: 1.25rem;
  border: 0;
  border-radius: var(--av-radius-large);
  box-shadow: var(--av-shadow);
  color: var(--av-text);
}
.confirm-dialog::backdrop {
  background: rgba(47, 46, 51, 0.45);
}
.confirm-dialog__title {
  font-size: 1.15rem;
}
.confirm-dialog__body {
  margin: 0.75rem 0 1.25rem;
}
.confirm-dialog__buttons {
  display: flex;
  justify-content: flex-end;
  gap: 0.5rem;
}
</style>
