<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { getStatus } from '@/api/system';

// Placeholder screen for the skeleton: shows that the SPA reaches the API on the same origin.
const version = ref<string>('…');

onMounted(async () => {
  try {
    version.value = (await getStatus()).version;
  } catch {
    version.value = 'niet bereikbaar';
  }
});
</script>

<template>
  <main>
    <h1>Avanta Reizen</h1>
    <p>Nieuwe omgeving in opbouw. Versie API: {{ version }}</p>
  </main>
</template>
