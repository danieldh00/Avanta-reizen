<script setup lang="ts">
// Shown when a list has no rows. The default slot can hold an action, such as a button to add the first item.
const { title = 'Niets gevonden' } = defineProps<{ title?: string }>();
</script>

<template>
  <div class="empty-state">
    <p class="empty-state__title">{{ title }}</p>
    <slot />
  </div>
</template>

<style scoped>
.empty-state {
  display: grid;
  justify-items: center;
  gap: 0.5rem;
  padding: 2rem 1rem;
  color: var(--av-text);
  text-align: center;
}
.empty-state__title {
  margin: 0;
  font-weight: 600;
  color: var(--av-ink);
}
</style>
