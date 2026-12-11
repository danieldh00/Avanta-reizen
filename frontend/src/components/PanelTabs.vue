<script setup lang="ts">
import { ref } from 'vue';
import type { PanelTab } from './types';

// Tabs inside a side panel (Gegevens, Vertrekken, Foto's). Keyboard: arrow keys move between tabs (WAI-ARIA tabs).
// The panel content is rendered by the parent for the chosen key.
const model = defineModel<string>({ required: true });

const { tabs } = defineProps<{ tabs: readonly PanelTab[]; label: string }>();

const buttons = ref<HTMLButtonElement[]>([]);

function move(step: number): void {
  const index = tabs.findIndex((tab) => tab.key === model.value);
  const next = tabs[(index + step + tabs.length) % tabs.length];
  if (!next) return;
  model.value = next.key;
  buttons.value[tabs.indexOf(next)]?.focus();
}
</script>

<template>
  <div
    class="panel-tabs"
    role="tablist"
    :aria-label="label"
    @keydown.right.prevent="move(1)"
    @keydown.left.prevent="move(-1)"
  >
    <button
      v-for="tab in tabs"
      :key="tab.key"
      ref="buttons"
      class="panel-tabs__tab"
      type="button"
      role="tab"
      :aria-selected="tab.key === model"
      :tabindex="tab.key === model ? 0 : -1"
      @click="model = tab.key"
    >
      {{ tab.label }}<template v-if="tab.count !== undefined"> ({{ tab.count }})</template>
    </button>
  </div>
</template>

<style scoped>
.panel-tabs {
  display: flex;
  gap: 1.25rem;
  padding: 0 1.25rem;
  overflow-x: auto;
  border-bottom: 1px solid var(--av-line);
  scrollbar-width: none;
}
.panel-tabs__tab {
  padding: 0.6rem 0;
  border: 0;
  background: none;
  color: var(--av-text);
  font: inherit;
  font-size: 14px;
  white-space: nowrap;
  cursor: pointer;
}
.panel-tabs__tab[aria-selected='true'] {
  color: var(--av-ink);
  font-weight: 700;
  box-shadow: inset 0 -2px 0 var(--av-accent);
}
@media (max-width: 719px) {
  .panel-tabs {
    padding: 0 0.75rem;
  }
}
</style>
