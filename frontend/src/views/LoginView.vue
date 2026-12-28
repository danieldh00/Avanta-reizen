<script setup lang="ts">
import { ref } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import { safeRedirect } from '@/router/safe-redirect';
import { clearSession, ensureSession } from '@/session';
import LoginSteps from './LoginSteps.vue';

// Login screen of the CRM and Beheer. After logging in the user goes back to the page they wanted (?terug=), but only
// to a path on this site.
const route = useRoute();
const router = useRouter();
const step = ref<'password' | 'code'>('password');

async function enter(): Promise<void> {
  clearSession();
  await ensureSession();
  // Without a return path the user lands on the CRM overview, not on the placeholder start page.
  await router.replace(safeRedirect(route.query.terug, '/app'));
}
</script>

<template>
  <main class="login">
    <div class="login__card">
      <p class="login__brand">Avanta Reizen</p>
      <h1 class="login__title">{{ step === 'code' ? 'Tweestapsverificatie' : 'Inloggen' }}</h1>
      <LoginSteps v-model:step="step" :done="enter">
        <p class="login__forgot"><RouterLink to="/wachtwoord-vergeten">Wachtwoord vergeten?</RouterLink></p>
      </LoginSteps>
    </div>
  </main>
</template>

<style scoped>
.login__forgot {
  margin: 0;
  text-align: center;
}
.login {
  display: grid;
  place-items: center;
  min-height: 100vh;
  padding: 1.5rem 1rem;
  background: var(--av-ground);
}
.login__card {
  display: grid;
  gap: 1rem;
  width: 100%;
  max-width: 400px;
  padding: 2rem;
  border: 1px solid var(--av-line);
  border-radius: var(--av-radius-large);
  background: var(--av-surface);
}
.login__brand {
  margin: 0;
  font-size: 14px;
  font-weight: 600;
  color: var(--av-accent);
}
.login__title {
  margin: 0 0 0.25rem;
  font-size: 24px;
  color: var(--av-ink);
}
@media (max-width: 480px) {
  .login__card {
    padding: 1.5rem 1.25rem;
  }
}
</style>
