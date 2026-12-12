<script setup lang="ts">
// Fixed button bar of an edit screen: the destructive action (Verwijderen) on the left, Opslaan on the right, in one
// bar (house rule). Slot "start" holds the left side, the default slot the right side.
</script>

<template>
  <div class="action-bar">
    <div class="action-bar__start"><slot name="start" /></div>
    <div class="action-bar__end"><slot /></div>
  </div>
</template>

<style scoped>
.action-bar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 0.5rem;
  padding: 0.75rem 1.25rem;
  border-top: 1px solid var(--av-line);
  background: var(--av-surface);
}
.action-bar__start,
.action-bar__end {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 0.5rem;
}
@media (max-width: 719px) {
  .action-bar {
    padding: 0.6rem 0.75rem;
  }
}
</style>
