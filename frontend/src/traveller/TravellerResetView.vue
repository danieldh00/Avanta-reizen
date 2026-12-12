<script setup lang="ts">
import { reactive, ref } from 'vue';
import { RouterLink } from 'vue-router';
import { resetTravellerPassword } from '@/api/traveller';
import { AppButton, NoticeMessage, TextInput } from '@/components';
import { useSubmit } from '@/composables/useSubmit';
import { takeTokenFromHash } from './session';

// /account/wachtwoord-herstellen#<token>: choose a new password with the link from the e-mail. All sessions end.
const token = takeTokenFromHash();
const form = reactive({ password: '', password_confirmation: '' });
const done = ref<string | null>(null);

const { busy, error, fieldError, fieldErrors, submit } = useSubmit(async () => {
  try {
    done.value = await resetTravellerPassword({ token, ...form });
  } finally {
    form.password = '';
    form.password_confirmation = '';
  }
});
</script>

<template>
  <NoticeMessage v-if="token === ''" tone="error">
    Deze link is niet volledig. Vraag een
    <RouterLink :to="{ name: 'traveller-forgot' }">nieuwe link</RouterLink> aan.
  </NoticeMessage>
  <template v-else-if="done">
    <NoticeMessage tone="success">{{ done }}</NoticeMessage>
    <p><RouterLink :to="{ name: 'traveller-login' }">Inloggen</RouterLink></p>
  </template>
  <form v-else class="traveller-form" novalidate @submit.prevent="submit">
    <NoticeMessage v-if="error && Object.keys(fieldErrors).length === 0" tone="error">{{ error }}</NoticeMessage>
    <TextInput
      v-model="form.password"
      label="Nieuw wachtwoord"
      type="password"
      autocomplete="new-password"
      help="Minstens 12 tekens."
      required
      :error="fieldError('password')"
    />
    <TextInput
      v-model="form.password_confirmation"
      label="Nieuw wachtwoord nogmaals"
      type="password"
      autocomplete="new-password"
      required
      :error="fieldError('password_confirmation')"
    />
    <AppButton type="submit" :busy="busy">Wachtwoord opslaan</AppButton>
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
