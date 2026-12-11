<script setup lang="ts">
import AppIcon from './AppIcon.vue';
import { activeToasts, dismissToast } from './toast';

// Renders the toasts of showToast() at the bottom right (above the action bar on a phone). Included once, in AppShell.
</script>

<template>
  <div class="toast-host" role="status" aria-live="polite">
    <div
      v-for="toast in activeToasts"
      :key="toast.id"
      class="toast-host__toast"
      :class="`toast-host__toast--${toast.tone}`"
    >
      <AppIcon :name="toast.tone === 'success' ? 'check' : 'warning'" />
      <span>{{ toast.message }}</span>
      <button type="button" class="toast-host__close" @click="dismissToast(toast.id)">
        <AppIcon name="close" /><span class="visually-hidden">Melding sluiten</span>
      </button>
    </div>
  </div>
</template>

<style scoped>
.toast-host {
  position: fixed;
  right: 1.5rem;
  bottom: 1.5rem;
  z-index: 90;
  display: grid;
  gap: 0.5rem;
}
.toast-host__toast {
  display: flex;
  align-items: center;
  gap: 0.6rem;
  padding: 0.6rem 0.6rem 0.6rem 1rem;
  border-radius: var(--av-radius-large);
  background: var(--av-ink);
  color: #fff;
  font-size: 14px;
  box-shadow: var(--av-shadow);
}
.toast-host__toast--error {
  background: var(--av-danger);
}
.toast-host__close {
  display: grid;
  place-items: center;
  width: 28px;
  height: 28px;
  padding: 0;
  border: 0;
  background: none;
  color: inherit;
  cursor: pointer;
}
@media (max-width: 719px) {
  .toast-host {
    right: 0.75rem;
    bottom: 5rem;
    left: 0.75rem;
  }
}
</style>
