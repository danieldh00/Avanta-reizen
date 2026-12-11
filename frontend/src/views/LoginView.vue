<script setup lang="ts">
import { computed, reactive } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import { login } from '@/api/auth';
import { AppButton, CheckboxInput, EmailInput, NoticeMessage, TextInput } from '@/components';
import { useSubmit } from '@/composables/useSubmit';
import { safeRedirect } from '@/router/safe-redirect';
import { clearSession, ensureSession } from '@/session';

// Login screen of the CRM, Beheer and the traveller account. After logging in the user goes back to the page they
// wanted (?terug=), but only to a path on this site.
const route = useRoute();
const router = useRouter();
const form = reactive({ email: '', password: '', remember: false });

const { busy, error, fieldErrors, fieldError, submit } = useSubmit(async () => {
  try {
    await login(form);
  } finally {
    // Wrong or right: the password never stays in memory longer than needed.
    form.password = '';
  }
  clearSession();
  await ensureSession();
  await router.replace(safeRedirect(route.query.terug));
});

// A 422 shows its messages next to the fields (wrong credentials under the e-mail address); anything else, such as
// too many attempts or no connection, above the form.
const generalError = computed(() => (Object.keys(fieldErrors.value).length === 0 ? error.value : null));
</script>

<template>
  <main class="login">
    <form class="login__card" novalidate @submit.prevent="submit">
      <p class="login__brand">Avanta Reizen</p>
      <h1 class="login__title">Inloggen</h1>

      <NoticeMessage v-if="generalError" tone="error">{{ generalError }}</NoticeMessage>

      <EmailInput v-model="form.email" required :error="fieldError('email')" />
      <TextInput
        v-model="form.password"
        label="Wachtwoord"
        type="password"
        autocomplete="current-password"
        required
        :error="fieldError('password')"
      />
      <CheckboxInput
        v-model="form.remember"
        label="Ingelogd blijven"
        help="Alleen op een eigen apparaat. Werkt niet voor accounts met toegang tot bijzondere persoonsgegevens."
      />

      <AppButton type="submit" :busy="busy">Inloggen</AppButton>
      <p class="login__forgot"><RouterLink to="/wachtwoord-vergeten">Wachtwoord vergeten?</RouterLink></p>
    </form>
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
