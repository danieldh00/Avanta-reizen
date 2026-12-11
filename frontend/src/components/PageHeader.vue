<script setup lang="ts">
// Title of a screen with an optional subtitle (for example a count) and the screen's actions on the right.
defineProps<{ title: string; subtitle?: string | undefined }>();
</script>

<template>
  <header class="page-header">
    <div class="page-header__text">
      <h1 class="page-header__title">{{ title }}</h1>
      <p v-if="subtitle" class="page-header__subtitle">{{ subtitle }}</p>
    </div>
    <div v-if="$slots.actions" class="page-header__actions"><slot name="actions" /></div>
  </header>
</template>

<style scoped>
.page-header {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 0.75rem 1rem;
  margin: 0 0 1rem;
}
.page-header__text {
  min-width: 0;
}
.page-header__title {
  font-size: 1.6rem;
  overflow-wrap: anywhere;
}
.page-header__subtitle {
  margin: 0.1rem 0 0;
  font-size: 14px;
  color: var(--av-muted);
}
.page-header__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
}
@media (max-width: 719px) {
  .page-header__title {
    font-size: 1.35rem;
  }
}
</style>
