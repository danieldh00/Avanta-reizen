<script setup lang="ts">
import { onUnmounted } from 'vue';
import { RouterLink, RouterView, useRoute, useRouter } from 'vue-router';
import { logoutTraveller, onTravellerUnauthorized } from '@/api/traveller';
import { AppButton } from '@/components';
import { clearTraveller, useTraveller } from './session';

// Frame of the traveller account under /account: the look of the public site (own header, no CRM menu).
const traveller = useTraveller();
const route = useRoute();
const router = useRouter();

// The session ended while a screen was open: to the login screen, and after that back to the same page.
onTravellerUnauthorized(() => {
  clearTraveller();
  if (route.name === 'traveller-login') return;
  void router.push({ name: 'traveller-login', query: { terug: route.fullPath, verlopen: 'ja' } });
});
onUnmounted(() => {
  onTravellerUnauthorized(null);
});

async function logout(): Promise<void> {
  try {
    await logoutTraveller();
  } finally {
    clearTraveller();
    await router.push({ name: 'traveller-login' });
  }
}
</script>

<template>
  <div class="traveller">
    <header class="traveller__header">
      <a class="traveller__brand" href="/">Avanta Reizen</a>
      <nav v-if="traveller" class="traveller__nav" aria-label="Mijn account">
        <RouterLink :to="{ name: 'traveller-trips' }">Mijn reizen</RouterLink>
        <RouterLink :to="{ name: 'traveller-data' }">Mijn gegevens</RouterLink>
        <AppButton variant="outline" @click="logout">Uitloggen</AppButton>
      </nav>
    </header>
    <main class="traveller__main">
      <h1 class="traveller__title">{{ route.meta.title }}</h1>
      <RouterView />
    </main>
  </div>
</template>

<style scoped>
.traveller {
  min-height: 100vh;
  background: var(--av-ground);
}
.traveller__header {
  display: flex;
  flex-wrap: wrap;
  gap: 0.75rem 1.5rem;
  align-items: center;
  justify-content: space-between;
  padding: 0.75rem 1.5rem;
  background: var(--av-nav);
}
.traveller__brand {
  font-size: 18px;
  font-weight: 600;
  color: #fff;
  text-decoration: none;
}
.traveller__nav {
  display: flex;
  flex-wrap: wrap;
  gap: 1rem;
  align-items: center;
}
.traveller__nav a {
  color: #fff;
}
.traveller__main {
  display: grid;
  gap: 1rem;
  max-width: 44rem;
  margin: 0 auto;
  padding: 2rem 1rem;
}
.traveller__title {
  margin: 0;
  font-size: 26px;
  color: var(--av-ink);
}
</style>
