<script setup lang="ts">
// Shown while data loads. The text is announced politely; the animation stops for people who prefer less motion.
const { label = 'Laden…' } = defineProps<{ label?: string }>();
</script>

<template>
  <div class="loading-state" role="status">
    <span class="loading-state__spinner" aria-hidden="true"></span>
    <span>{{ label }}</span>
  </div>
</template>

<style scoped>
.loading-state {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 0.6rem;
  padding: 2rem 1rem;
  color: var(--av-text);
}
.loading-state__spinner {
  width: 18px;
  height: 18px;
  border: 2px solid var(--av-line);
  border-top-color: var(--av-accent);
  border-radius: 50%;
  animation: loading-spin 0.8s linear infinite;
}
@keyframes loading-spin {
  to {
    transform: rotate(360deg);
  }
}
@media (prefers-reduced-motion: reduce) {
  .loading-state__spinner {
    animation: none;
  }
}
</style>
