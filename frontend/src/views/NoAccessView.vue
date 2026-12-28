<script setup lang="ts">
import { RouterLink } from 'vue-router';

// Shown when a logged-in user opens a screen without the right for it. The server refuses the data as well.
</script>

<template>
  <main class="no-access">
    <h1>Geen toegang</h1>
    <p>Je hebt geen recht om dit scherm te openen. Vraag de beheerder om het recht als je het nodig hebt.</p>
    <p><RouterLink :to="{ name: 'overview' }">Naar het overzicht</RouterLink></p>
  </main>
</template>

<style scoped>
.no-access {
  padding: 2rem 1rem;
}
</style>
