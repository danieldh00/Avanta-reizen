<script setup lang="ts">
import AppIcon from './AppIcon.vue';
import type { IconName } from './icons';

// The one button of the library. Primary is the main action of a screen; danger is used for Verwijderen.
const {
  variant = 'primary',
  type = 'button',
  icon,
} = defineProps<{
  variant?: 'primary' | 'secondary' | 'outline' | 'danger';
  type?: 'button' | 'submit';
  icon?: IconName;
  busy?: boolean;
  disabled?: boolean;
  /** Show only the icon; the slot text stays available to screen readers. */
  iconOnly?: boolean;
}>();

defineEmits<{ click: [event: MouseEvent] }>();
</script>

<template>
  <button
    class="app-button"
    :class="[`app-button--${variant}`, { 'app-button--icon-only': iconOnly }]"
    :type="type"
    :disabled="disabled || busy"
    :aria-busy="busy || undefined"
    @click="$emit('click', $event)"
  >
    <AppIcon v-if="icon" :name="icon" />
    <span :class="{ 'visually-hidden': iconOnly }"><slot /></span>
  </button>
</template>

<style scoped>
.app-button {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 0.4rem;
  min-height: 40px;
  padding: 0.5rem 1rem;
  border: 0;
  border-radius: var(--av-radius);
  font: 600 15px/1.2 var(--av-font);
  white-space: nowrap;
  cursor: pointer;
}
.app-button:disabled {
  cursor: default;
  opacity: 0.6;
}
.app-button--primary {
  background: var(--av-accent);
  color: #fff;
}
.app-button--primary:hover:not(:disabled) {
  background: var(--av-accent-dark);
}
.app-button--secondary {
  background: var(--av-surface);
  color: var(--av-ink);
  box-shadow: inset 0 0 0 1px var(--av-line-strong);
}
.app-button--outline {
  background: var(--av-surface);
  color: var(--av-accent);
  box-shadow: inset 0 0 0 1px var(--av-accent);
}
.app-button--secondary:hover:not(:disabled),
.app-button--outline:hover:not(:disabled) {
  background: var(--av-ground);
}
.app-button--danger {
  background: var(--av-surface);
  color: var(--av-danger);
  box-shadow: inset 0 0 0 1px var(--av-danger-line);
}
.app-button--danger:hover:not(:disabled) {
  background: #fbefed;
}
.app-button--icon-only {
  width: 40px;
  padding: 0;
}
@media (max-width: 719px) {
  .app-button {
    min-height: 44px;
  }
  .app-button--icon-only {
    width: 44px;
  }
}
</style>
