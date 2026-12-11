<script setup lang="ts">
import type { FilterChip } from './types';

// Quick filters as round buttons (Komend, Concept, Vol). Exactly one is active; aria-pressed tells which.
const model = defineModel<string>({ required: true });

defineProps<{ chips: readonly FilterChip[]; label: string }>();
</script>

<template>
  <div class="filter-chips" role="group" :aria-label="label">
    <button
      v-for="chip in chips"
      :key="chip.value"
      class="filter-chips__chip"
      type="button"
      :aria-pressed="chip.value === model"
      @click="model = chip.value"
    >
      {{ chip.label }}
      <span v-if="chip.count !== undefined" class="filter-chips__count">{{ chip.count }}</span>
    </button>
  </div>
</template>

<style scoped>
.filter-chips {
  display: flex;
  flex-wrap: wrap;
  gap: 0.4rem;
}
.filter-chips__chip {
  display: inline-flex;
  align-items: center;
  gap: 0.4rem;
  min-height: 32px;
  padding: 0.2rem 0.75rem;
  border: 1px solid var(--av-line);
  border-radius: 999px;
  background: var(--av-surface);
  color: var(--av-text);
  font: inherit;
  font-size: 14px;
  white-space: nowrap;
  cursor: pointer;
}
.filter-chips__chip:hover {
  border-color: var(--av-accent);
  color: var(--av-accent-dark);
}
.filter-chips__chip[aria-pressed='true'] {
  border-color: var(--av-accent);
  background: var(--av-accent);
  color: #fff;
  font-weight: 600;
}
.filter-chips__count {
  min-width: 1.4rem;
  padding: 0 0.35rem;
  border-radius: 999px;
  background: var(--av-ground);
  color: var(--av-ink);
  font-size: 12px;
  font-weight: 600;
  text-align: center;
}
.filter-chips__chip[aria-pressed='true'] .filter-chips__count {
  background: #fff;
  color: var(--av-accent-dark);
}
@media (max-width: 719px) {
  .filter-chips {
    flex-wrap: nowrap;
    overflow-x: auto;
    scrollbar-width: none;
  }
}
</style>
