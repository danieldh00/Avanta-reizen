<script setup lang="ts">
import { computed } from 'vue';
import AppIcon from './AppIcon.vue';

// Paging under a list: "1–10 van 36" and the page buttons, with at most five page numbers around the current page.
const page = defineModel<number>('page', { required: true });

const { total, pageSize } = defineProps<{ total: number; pageSize: number }>();

const pageCount = computed(() => Math.max(1, Math.ceil(total / pageSize)));
const range = computed(() => {
  const first = total === 0 ? 0 : (page.value - 1) * pageSize + 1;
  return `${String(first)}–${String(Math.min(total, page.value * pageSize))} van ${String(total)}`;
});
const pages = computed(() => {
  const start = Math.max(1, Math.min(page.value - 2, pageCount.value - 4));
  return Array.from({ length: Math.min(5, pageCount.value) }, (_, offset) => start + offset);
});
</script>

<template>
  <nav class="list-pagination" aria-label="Bladeren">
    <span class="list-pagination__range">{{ range }}</span>
    <div v-if="pageCount > 1" class="list-pagination__pages">
      <button type="button" :disabled="page === 1" @click="page = page - 1">
        <AppIcon name="back" /><span class="visually-hidden">Vorige pagina</span>
      </button>
      <button
        v-for="number in pages"
        :key="number"
        type="button"
        :aria-current="number === page ? 'page' : undefined"
        @click="page = number"
      >
        <span class="visually-hidden">Pagina </span>{{ number }}
      </button>
      <button type="button" :disabled="page === pageCount" @click="page = page + 1">
        <AppIcon name="forward" /><span class="visually-hidden">Volgende pagina</span>
      </button>
    </div>
  </nav>
</template>

<style scoped>
.list-pagination {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 0.5rem;
  padding: 0.55rem 0.9rem;
  border-top: 1px solid var(--av-line);
  font-size: 14px;
}
.list-pagination__pages {
  display: flex;
  gap: 0.25rem;
}
.list-pagination button {
  display: grid;
  place-items: center;
  min-width: 32px;
  height: 32px;
  padding: 0 0.4rem;
  border: 1px solid var(--av-line);
  border-radius: var(--av-radius);
  background: var(--av-surface);
  color: var(--av-ink);
  font: inherit;
  cursor: pointer;
}
.list-pagination button:disabled {
  opacity: 0.4;
  cursor: default;
}
.list-pagination button[aria-current='page'] {
  border-color: var(--av-accent);
  background: var(--av-accent);
  color: #fff;
  font-weight: 600;
}
@media (max-width: 719px) {
  .list-pagination {
    justify-content: center;
  }
  .list-pagination button {
    min-width: 40px;
    height: 40px;
  }
}
</style>
