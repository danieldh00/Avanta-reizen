<script setup lang="ts">
import { nextTick, ref, useId, watch } from 'vue';

// A modal window over the screen: the native modal <dialog>, which traps focus and closes on Escape (only the dialog,
// not the panel it sits in). The content goes in the default slot; `opened` tells when it is there, for the focus.
const { open } = defineProps<{ open: boolean; title: string }>();
const emit = defineEmits<{ opened: []; cancel: [] }>();

const dialog = ref<HTMLDialogElement | null>(null);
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
      emit('opened');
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
    class="modal-dialog"
    :aria-labelledby="titleId"
    @cancel.prevent="emit('cancel')"
    @keydown.esc.stop
  >
    <h2 :id="titleId" class="modal-dialog__title">{{ title }}</h2>
    <slot />
  </dialog>
</template>

<style scoped>
.modal-dialog {
  width: min(28rem, calc(100vw - 1.5rem));
  padding: 1.25rem;
  border: 0;
  border-radius: var(--av-radius-large);
  box-shadow: var(--av-shadow);
  color: var(--av-text);
}
.modal-dialog::backdrop {
  background: rgba(47, 46, 51, 0.45);
}
.modal-dialog__title {
  font-size: 1.15rem;
}
</style>
