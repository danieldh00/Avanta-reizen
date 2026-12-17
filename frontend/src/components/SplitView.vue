<script setup lang="ts">
// The fixed screen layout chosen in package 0.6 (option B, shared screen): the list on the left and, when a record is
// open, the side panel docked on the right (520px). Below 1024px the panel covers the whole screen.
defineProps<{ panelOpen: boolean }>();
</script>

<template>
  <div class="split-view" :class="{ 'split-view--open': panelOpen }">
    <div class="split-view__list"><slot /></div>
    <div v-if="panelOpen" class="split-view__panel"><slot name="panel" /></div>
  </div>
</template>

<style scoped>
.split-view {
  display: flex;
  min-height: calc(100vh - var(--av-header-height));
}
.split-view__list {
  flex: 1;
  min-width: 0;
  padding: 1.5rem 1.5rem 3rem;
}
/* One distance between all blocks of a screen; it collapses with the bottom margin of PageHeader and FilterBar. */
.split-view__list > :deep(* + *:not(dialog)) {
  margin-top: var(--av-block-gap);
}
.split-view__panel {
  position: sticky;
  top: var(--av-header-height);
  flex: none;
  width: var(--av-panel-width);
  height: calc(100vh - var(--av-header-height));
  border-left: 1px solid var(--av-line);
}
@media (max-width: 1023px) {
  .split-view__panel {
    position: fixed;
    inset: 0;
    z-index: 60;
    width: auto;
    height: auto;
    border: 0;
  }
}
@media (max-width: 719px) {
  .split-view__list {
    padding: 1rem 0.75rem 5rem;
  }
}
</style>
