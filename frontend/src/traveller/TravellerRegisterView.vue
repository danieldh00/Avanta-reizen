<script setup lang="ts">
import { reactive, ref } from 'vue';
import { RouterLink } from 'vue-router';
import { registerTraveller } from '@/api/traveller';
import { AppButton, EmailInput, NoticeMessage, TextInput } from '@/components';
import { useSubmit } from '@/composables/useSubmit';

// /account/registreren: ask for an account. The answer is the same for every address; the link to confirm comes by e-mail.
const form = reactive({ email: '', password: '', password_confirmation: '' });
const sent = ref<string | null>(null);

const { busy, error, fieldError, fieldErrors, submit } = useSubmit(async () => {
  try {
    sent.value = await registerTraveller({ ...form });
  } finally {
    form.password = '';
    form.password_confirmation = '';
  }
});
</script>

<template>
  <NoticeMessage v-if="sent" tone="success">{{ sent }}</NoticeMessage>
  <form v-else class="traveller-form" novalidate @submit.prevent="submit">
    <p>
      Met een account zie je je aanmeldingen en haal je je gegevens op. Je ontvangt een e-mail om het adres te
      bevestigen.
    </p>
    <NoticeMessage v-if="error && Object.keys(fieldErrors).length === 0" tone="error">{{ error }}</NoticeMessage>
    <EmailInput v-model="form.email" required :error="fieldError('email')" />
    <TextInput
      v-model="form.password"
      label="Wachtwoord"
      type="password"
      autocomplete="new-password"
      help="Minstens 12 tekens."
      required
      :error="fieldError('password')"
    />
    <TextInput
      v-model="form.password_confirmation"
      label="Wachtwoord nogmaals"
      type="password"
      autocomplete="new-password"
      required
      :error="fieldError('password_confirmation')"
    />
    <AppButton type="submit" :busy="busy">Account maken</AppButton>
    <p>Al een account? <RouterLink :to="{ name: 'traveller-login' }">Inloggen</RouterLink></p>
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
