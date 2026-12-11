<script setup lang="ts">
import { onMounted, ref } from 'vue';

// Placeholder screen for the skeleton: shows that the SPA reaches the API on the same origin.
// Phase 0.3 replaces the bare fetch with api.request() and a Zod schema.
const version = ref<string>('…');

onMounted(async () => {
  const response = await fetch('/api/status', { headers: { Accept: 'application/json' } });
  if (!response.ok) {
    version.value = 'niet bereikbaar';
    return;
  }
  const body: unknown = await response.json();
  version.value =
    typeof body === 'object' && body !== null && 'version' in body && typeof body.version === 'string'
      ? body.version
      : 'onbekend';
});
</script>

<template>
  <main>
    <h1>Avanta Reizen</h1>
    <p>Nieuwe omgeving in opbouw. Versie API: {{ version }}</p>
  </main>
</template>
