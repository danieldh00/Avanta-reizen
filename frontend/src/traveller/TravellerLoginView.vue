<script setup lang="ts">
import { reactive } from 'vue';
import { RouterLink, useRouter } from 'vue-router';
import { loginTraveller } from '@/api/traveller';
import { AppButton, EmailInput, NoticeMessage, TextInput } from '@/components';
import { useSubmit } from '@/composables/useSubmit';
import { refreshTraveller } from './session';

// /account/inloggen: log in as traveller with e-mail address and password.
const router = useRouter();
const form = reactive({ email: '', password: '' });

const { busy, error, fieldError, submit } = useSubmit(async () => {
  try {
    await loginTraveller({ ...form });
  } finally {
    form.password = '';
  }
  await refreshTraveller();
  await router.replace({ name: 'traveller-trips' });
});
</script>

<template>
  <form class="traveller-form" novalidate @submit.prevent="submit">
    <NoticeMessage v-if="error && !fieldError('email')" tone="error">{{ error }}</NoticeMessage>
    <EmailInput v-model="form.email" required :error="fieldError('email')" />
    <TextInput
      v-model="form.password"
      label="Wachtwoord"
      type="password"
      autocomplete="current-password"
      required
      :error="fieldError('password')"
    />
    <AppButton type="submit" :busy="busy">Inloggen</AppButton>
    <p>
      <RouterLink :to="{ name: 'traveller-forgot' }">Wachtwoord vergeten?</RouterLink> ·
      <RouterLink :to="{ name: 'traveller-register' }">Account maken</RouterLink>
    </p>
  </form>
</template>

<style scoped>
.traveller-form {
  display: grid;
  gap: 1rem;
  padding: 1.5rem;
  border: 1px solid var(--av-line);
  border-radius: var(--av-radius-large);
  background: var(--av-surface);
}
p {
  margin: 0;
}
</style>
