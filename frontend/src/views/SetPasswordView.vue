<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import { resetPassword } from '@/api/account';
import { logout } from '@/api/auth';
import { acceptInvite } from '@/api/users';
import { AppButton, NoticeMessage, TextInput } from '@/components';
import { useSubmit } from '@/composables/useSubmit';
import { cleanAddress } from '@/router/clean-address';
import { LOGIN_ROUTE } from '@/router/guard';
import { clearSession, ensureSession, type SessionUser } from '@/session';

// /wachtwoord-instellen#token=…&email=…: the first password of an invited user (purpose invite), and
// /wachtwoord-herstellen#token=…&email=…: a new password after "Wachtwoord vergeten" (purpose reset). Public routes;
// the token from the mail is the proof. It sits behind the `#`, so it reaches no server log, and is taken out of the
// address bar at once. Mails sent before this change still have it as `?token=…`.
const props = withDefaults(defineProps<{ purpose?: 'invite' | 'reset' }>(), { purpose: 'invite' });
const TEXT = {
  invite: {
    title: 'Wachtwoord instellen',
    incomplete: 'Deze link is onvolledig. Open de link uit de e-mail opnieuw of vraag een nieuwe uitnodiging.',
    button: 'Wachtwoord instellen',
  },
  reset: {
    title: 'Nieuw wachtwoord kiezen',
    incomplete: 'Deze link is onvolledig. Open de link uit de e-mail opnieuw of vraag een nieuwe link aan.',
    button: 'Wachtwoord opslaan',
  },
} as const;
const text = computed(() => TEXT[props.purpose]);
const route = useRoute();
const router = useRouter();
const token = ref('');
const email = ref('');
watch(
  () => [route.hash, route.query] as const,
  ([hash, query]) => {
    const link = new URLSearchParams(hash.replace(/^#/, ''));
    const read = (name: 'token' | 'email'): string => {
      const old = query[name];
      return link.get(name) ?? (typeof old === 'string' ? old : '');
    };
    token.value = read('token');
    email.value = read('email');
    if (token.value !== '') cleanAddress();
  },
  { immediate: true },
);
const password = ref('');
const confirmation = ref('');
const done = ref<string | null>(null);
// Someone else (for example the administrator who sent the invitation) may be logged in in this browser.
const loggedInAs = ref<SessionUser | null>(null);

const submit = useSubmit(async () => {
  try {
    const input = {
      email: email.value,
      token: token.value,
      password: password.value,
      confirmation: confirmation.value,
    };
    done.value = props.purpose === 'reset' ? await resetPassword(input) : await acceptInvite(input);
  } finally {
    password.value = '';
    confirmation.value = '';
  }
  clearSession();
  // The password is saved either way; without a known session the normal link to the login screen is right.
  loggedInAs.value = await ensureSession().catch(() => null);
});

const signOut = useSubmit(async () => {
  await logout();
  clearSession();
  await router.push({ name: LOGIN_ROUTE });
});

const linkError = computed(() => submit.fieldError('email') ?? submit.fieldError('token'));
const generalError = computed(() =>
  linkError.value === undefined && submit.fieldError('password') === undefined ? submit.error.value : null,
);
</script>

<template>
  <main class="set-password">
    <p class="set-password__brand">Avanta Reizen</p>
    <h1>{{ text.title }}</h1>
    <template v-if="done">
      <NoticeMessage tone="success">{{ done }}</NoticeMessage>
      <template v-if="loggedInAs">
        <NoticeMessage v-if="signOut.error.value" tone="error">{{ signOut.error.value }}</NoticeMessage>
        <p>In deze browser is {{ loggedInAs.name }} nog ingelogd. Log uit om met {{ email }} in te loggen.</p>
        <AppButton :busy="signOut.busy.value" @click="signOut.submit">Uitloggen en naar inloggen</AppButton>
      </template>
      <p v-else><RouterLink :to="{ name: LOGIN_ROUTE }">Naar inloggen</RouterLink></p>
    </template>
    <NoticeMessage v-else-if="token === '' || email === ''" tone="error">
      {{ text.incomplete }}
    </NoticeMessage>
    <form v-else class="set-password__form" novalidate @submit.prevent="submit.submit">
      <p>Kies een wachtwoord voor {{ email }}. Minimaal 12 tekens; een lange zin is sterk en goed te onthouden.</p>
      <NoticeMessage v-if="linkError" tone="error">{{ linkError }}</NoticeMessage>
      <NoticeMessage v-if="generalError" tone="error">{{ generalError }}</NoticeMessage>
      <TextInput
        v-model="password"
        label="Nieuw wachtwoord"
        type="password"
        autocomplete="new-password"
        required
        :error="submit.fieldError('password')"
      />
      <TextInput
        v-model="confirmation"
        label="Herhaal het wachtwoord"
        type="password"
        autocomplete="new-password"
        required
      />
      <AppButton type="submit" :busy="submit.busy.value">{{ text.button }}</AppButton>
      <p v-if="purpose === 'reset' && linkError">
        <RouterLink to="/wachtwoord-vergeten">Vraag een nieuwe link aan</RouterLink>
      </p>
    </form>
  </main>
</template>

<style scoped>
.set-password {
  max-width: 28rem;
  margin: 0 auto;
  padding: 2rem 1rem;
}
.set-password__brand {
  color: var(--av-muted);
}
.set-password__form {
  display: grid;
  gap: 1rem;
}
</style>
