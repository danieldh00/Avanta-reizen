<script setup lang="ts">
// Padding around a CRM screen that is not a SplitView (overview, settings, checks): same spacing as the list of a
// SplitView, so every screen starts at the same distance from the menu and the header.
</script>

<template>
  <div class="page-container"><slot /></div>
</template>

<style scoped>
.page-container {
  padding: 1.5rem 1.5rem 3rem;
}
.page-container > :deep(* + *:not(dialog)) {
  margin-top: var(--av-block-gap);
}
@media (max-width: 719px) {
  .page-container {
    padding: 1rem 0.75rem 5rem;
  }
}
</style>
