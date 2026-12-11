<script setup lang="ts">
import { ref } from 'vue';
import { RouterLink } from 'vue-router';
import { requestPasswordReset } from '@/api/account';
import { AppButton, EmailInput, NoticeMessage } from '@/components';
import { useSubmit } from '@/composables/useSubmit';
import { LOGIN_ROUTE } from '@/router/guard';

// /wachtwoord-vergeten: ask for a link to choose a new password. Public route. The answer is the same for every
// address, so the screen never says whether an account exists.
const email = ref('');
const sent = ref<string | null>(null);

const submit = useSubmit(async () => {
  sent.value = await requestPasswordReset(email.value);
});
</script>

<template>
  <main class="forgot-password">
    <p class="forgot-password__brand">Avanta Reizen</p>
    <h1>Wachtwoord vergeten</h1>
    <NoticeMessage v-if="sent" tone="success">{{ sent }}</NoticeMessage>
    <form v-else class="forgot-password__form" novalidate @submit.prevent="submit.submit">
      <p>Vul je e-mailadres in. Je ontvangt een link om een nieuw wachtwoord te kiezen; die werkt 60 minuten.</p>
      <NoticeMessage v-if="submit.error.value && !submit.fieldError('email')" tone="error">
        {{ submit.error.value }}
      </NoticeMessage>
      <EmailInput v-model="email" required :error="submit.fieldError('email')" />
      <AppButton type="submit" :busy="submit.busy.value">Link versturen</AppButton>
    </form>
    <p><RouterLink :to="{ name: LOGIN_ROUTE }">Terug naar inloggen</RouterLink></p>
  </main>
</template>

<style scoped>
.forgot-password {
  max-width: 28rem;
  margin: 0 auto;
  padding: 2rem 1rem;
}
.forgot-password__brand {
  color: var(--av-muted);
}
.forgot-password__form {
  display: grid;
  gap: 1rem;
}
</style>
