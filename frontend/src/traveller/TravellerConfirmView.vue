<script setup lang="ts">
import { ref } from 'vue';
import { RouterLink, useRouter } from 'vue-router';
import { confirmTraveller } from '@/api/traveller';
import { AppButton, NoticeMessage, TextInput } from '@/components';
import { useSubmit } from '@/composables/useSubmit';
import { refreshTraveller, takeTokenFromHash } from './session';

// /account/bevestigen#<token>: the link from the e-mail. The token is taken from the address at once; the password
// proves the owner of the account, so a forwarded link alone does not open it.
const router = useRouter();
const token = takeTokenFromHash();
const password = ref('');

const { busy, error, fieldError, submit } = useSubmit(async () => {
  try {
    await confirmTraveller({ token, password: password.value });
  } finally {
    password.value = '';
  }
  await refreshTraveller();
  await router.replace({ name: 'traveller-trips' });
});
</script>

<template>
  <NoticeMessage v-if="token === ''" tone="error">
    Deze link is niet volledig. Open de link uit de e-mail opnieuw, of
    <RouterLink :to="{ name: 'traveller-register' }">maak een nieuw account</RouterLink>.
  </NoticeMessage>
  <form v-else class="traveller-form" novalidate @submit.prevent="submit">
    <p>Vul je wachtwoord in om je e-mailadres te bevestigen en in te loggen.</p>
    <NoticeMessage v-if="error && !fieldError('password')" tone="error">{{ error }}</NoticeMessage>
    <TextInput
      v-model="password"
      label="Wachtwoord"
      type="password"
      autocomplete="current-password"
      required
      :error="fieldError('password')"
    />
    <AppButton type="submit" :busy="busy">Bevestigen</AppButton>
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
