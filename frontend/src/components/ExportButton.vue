<script setup lang="ts">
import AppIcon from './AppIcon.vue';

// Downloads an export from the API. Exports are always Excel (.xlsx), never CSV: a link to anything else is refused.
const { href, label = 'Excel (.xlsx)' } = defineProps<{ href: string; label?: string }>();

const isExcel = (url: string): boolean => /\.xlsx(?:[?#]|$)/i.test(url);
</script>

<template>
  <a v-if="isExcel(href)" class="export-button" :href="href" download>
    <AppIcon name="download" />
    <span>{{ label }}</span>
  </a>
</template>

<style scoped>
.export-button {
  display: inline-flex;
  align-items: center;
  gap: 0.4rem;
  min-height: 40px;
  padding: 0.5rem 1rem;
  border-radius: var(--av-radius);
  background: var(--av-surface);
  color: var(--av-ink);
  box-shadow: inset 0 0 0 1px var(--av-line-strong);
  font-weight: 600;
  text-decoration: none;
  white-space: nowrap;
}
.export-button:hover {
  background: var(--av-ground);
}
</style>
