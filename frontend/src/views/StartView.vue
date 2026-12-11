<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { logout } from '@/api/auth';
import { getStatus } from '@/api/system';
import { AppButton, NoticeMessage } from '@/components';
import { useSubmit } from '@/composables/useSubmit';
import { LOGIN_ROUTE } from '@/router/guard';
import { clearSession, ensureSession, useSession } from '@/session';

// Placeholder screen until the CRM shell exists: shows that the SPA reaches the API and who is logged in.
const router = useRouter();
const { user } = useSession();
const version = ref<string>('…');

onMounted(async () => {
  try {
    version.value = (await getStatus()).version;
  } catch {
    version.value = 'niet bereikbaar';
  }
  try {
    await ensureSession();
  } catch {
    // Without a known session the page shows the login link; the version above stays correct.
  }
});

const signOut = useSubmit(async () => {
  await logout();
  clearSession();
  await router.push({ name: LOGIN_ROUTE });
});
</script>

<template>
  <main class="start">
    <h1>Avanta Reizen</h1>
    <p>Nieuwe omgeving in opbouw. Versie API: {{ version }}</p>
    <NoticeMessage v-if="signOut.error.value" tone="error">{{ signOut.error.value }}</NoticeMessage>
    <p v-if="user">
      Ingelogd als {{ user.name }}.
      <AppButton variant="outline" :busy="signOut.busy.value" @click="signOut.submit">Uitloggen</AppButton>
    </p>
    <p v-else><RouterLink :to="{ name: LOGIN_ROUTE }">Inloggen</RouterLink></p>
  </main>
</template>

<style scoped>
.start {
  padding: 2rem 1rem;
}
</style>
