<script setup lang="ts">
import { RouterLink } from 'vue-router';

// An address the SPA does not know: an old bookmark, or a link from the previous CRM. Inside /app the menu stays.
</script>

<template>
  <section class="not-found">
    <h1>Deze pagina bestaat niet</h1>
    <p>Het adres klopt niet (meer). Kies een onderdeel in het menu of ga terug naar het begin.</p>
    <p><RouterLink to="/app">Naar het overzicht</RouterLink></p>
  </section>
</template>

<style scoped>
.not-found {
  padding: 2rem 1rem;
}
</style>
