<script setup lang="ts">
import { ref } from 'vue';
import { RouterLink } from 'vue-router';
import { forgotTravellerPassword } from '@/api/traveller';
import { AppButton, EmailInput, NoticeMessage } from '@/components';
import { useSubmit } from '@/composables/useSubmit';

// /account/wachtwoord-vergeten: ask for a link to choose a new password; the answer is the same for every address.
const email = ref('');
const sent = ref<string | null>(null);

const { busy, error, fieldError, submit } = useSubmit(async () => {
  sent.value = await forgotTravellerPassword(email.value);
});
</script>

<template>
  <NoticeMessage v-if="sent" tone="success">{{ sent }}</NoticeMessage>
  <form v-else class="traveller-form" novalidate @submit.prevent="submit">
    <p>Vul je e-mailadres in. Je ontvangt een link om een nieuw wachtwoord te kiezen.</p>
    <NoticeMessage v-if="error && !fieldError('email')" tone="error">{{ error }}</NoticeMessage>
    <EmailInput v-model="email" required :error="fieldError('email')" />
    <AppButton type="submit" :busy="busy">Link versturen</AppButton>
  </form>
  <p><RouterLink :to="{ name: 'traveller-login' }">Terug naar inloggen</RouterLink></p>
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
