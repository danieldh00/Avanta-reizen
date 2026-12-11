<script setup lang="ts">
import { ICONS, type IconName } from './icons';

// Decorative line icon; the text next to it carries the meaning, so it is hidden from screen readers.
defineProps<{ name: IconName }>();
</script>

<template>
  <svg class="app-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
    <path v-for="(path, index) in ICONS[name]" :key="index" :d="path" />
  </svg>
</template>

<style scoped>
.app-icon {
  width: 18px;
  height: 18px;
  flex: none;
  fill: none;
  stroke: currentColor;
  stroke-width: 1.8;
  stroke-linecap: round;
  stroke-linejoin: round;
}
</style>
