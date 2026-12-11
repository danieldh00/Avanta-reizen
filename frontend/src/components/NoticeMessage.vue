<script setup lang="ts">
import { computed } from 'vue';
import AppIcon from './AppIcon.vue';
import type { IconName } from './icons';

// A message inside a screen or panel, for example after saving. Errors are announced at once (role alert), the rest
// politely (role status).
const { tone = 'info' } = defineProps<{
  tone?: 'info' | 'success' | 'warning' | 'error';
  dismissible?: boolean;
}>();

defineEmits<{ dismiss: [] }>();

const ICON_BY_TONE: Record<string, IconName> = {
  info: 'information',
  success: 'check',
  warning: 'warning',
  error: 'warning',
};
const icon = computed(() => ICON_BY_TONE[tone] ?? 'information');
</script>

<template>
  <div class="notice" :class="`notice--${tone}`" :role="tone === 'error' ? 'alert' : 'status'">
    <AppIcon :name="icon" />
    <div class="notice__text"><slot /></div>
    <button v-if="dismissible" class="notice__close" type="button" @click="$emit('dismiss')">
      <AppIcon name="close" />
      <span class="visually-hidden">Melding sluiten</span>
    </button>
  </div>
</template>

<style scoped>
.notice {
  display: flex;
  align-items: flex-start;
  gap: 0.6rem;
  padding: 0.65rem 0.9rem;
  border: 1px solid var(--av-line);
  border-left: 3px solid var(--av-accent);
  border-radius: var(--av-radius);
  background: var(--av-surface);
  color: var(--av-ink);
  font-size: 14px;
}
.notice > .app-icon {
  margin-top: 2px;
}
.notice--success {
  border-left-color: var(--av-green);
}
.notice--warning {
  border-left-color: #c58a1e;
}
.notice--error {
  border-left-color: var(--av-danger);
  background: #fdf6f5;
}
.notice__text {
  flex: 1;
  min-width: 0;
  overflow-wrap: anywhere;
}
.notice__close {
  display: grid;
  place-items: center;
  width: 28px;
  height: 28px;
  padding: 0;
  border: 0;
  border-radius: var(--av-radius);
  background: none;
  color: var(--av-muted);
  cursor: pointer;
}
</style>
