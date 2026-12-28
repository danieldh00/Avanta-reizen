<script setup lang="ts">
import { computed, reactive, ref } from 'vue';
import { login, logout } from '@/api/auth';
import { ApiError } from '@/api/errors';
import { completeLogin } from '@/api/two-factor';
import { AppButton, CheckboxInput, EmailInput, NoticeMessage, TextInput } from '@/components';
import { useSubmit } from '@/composables/useSubmit';
import { readSession, type SessionUser } from '@/session';

// The steps of logging in: e-mail address and password, and with two-factor authentication the code from the
// authenticator app or a recovery code. Used by the login screen and, with a fixed e-mail address, by the dialog of an
// ended session. `done` runs after the login, inside the same busy state: its errors show here too.
const { email = '', done } = defineProps<{ email?: string; done: () => Promise<void> }>();
const step = defineModel<'password' | 'code'>('step', { default: 'password' });

const form = reactive({ email, password: '', remember: false });
const otherUser = ref<SessionUser | null>(null);
const useRecoveryCode = ref(false);
const code = ref('');

const { busy, error, fieldErrors, fieldError, submit } = useSubmit(async () => {
  let needsCode: boolean;
  otherUser.value = null;
  try {
    needsCode = await login(form);
  } catch (caught) {
    if (!(caught instanceof ApiError) || caught.status !== 409) throw caught;
    await alreadyLoggedIn();
    return;
  } finally {
    // Wrong or right: the password never stays in memory longer than needed.
    form.password = '';
  }
  if (needsCode) step.value = 'code';
  else await done();
});

/** Logged in meanwhile in another tab: go on when it is the same user, otherwise ask to log out first. */
async function alreadyLoggedIn(): Promise<void> {
  const current = await readSession();
  if (current !== null && current.email.toLowerCase() !== form.email.trim().toLowerCase()) otherUser.value = current;
  else await done();
}

const signOut = useSubmit(async () => {
  await logout();
  otherUser.value = null;
});

const challenge = useSubmit(async () => {
  try {
    await completeLogin(useRecoveryCode.value ? { recoveryCode: code.value } : { code: code.value });
  } finally {
    code.value = '';
  }
  await done();
});

function toggleRecovery(): void {
  useRecoveryCode.value = !useRecoveryCode.value;
  code.value = '';
}

// A 422 shows its messages next to the fields (wrong credentials under the e-mail address); anything else, such as
// too many attempts or no connection, above the form. Without an e-mail field its message goes above the form too.
const generalError = computed(() =>
  Object.keys(fieldErrors.value).length === 0 ? error.value : email === '' ? null : (fieldError('email') ?? null),
);
const codeError = computed(() => challenge.fieldError('code') ?? challenge.fieldError('recovery_code'));
const challengeError = computed(() => (codeError.value === undefined ? challenge.error.value : null));
</script>

<template>
  <form v-if="step === 'code'" class="login-steps" novalidate @submit.prevent="challenge.submit">
    <p class="login-steps__intro">
      {{
        useRecoveryCode
          ? 'Vul een van je herstelcodes in. Elke code werkt één keer.'
          : 'Vul de code van zes cijfers uit je authenticator-app in.'
      }}
    </p>
    <NoticeMessage v-if="challengeError" tone="error">{{ challengeError }}</NoticeMessage>
    <TextInput
      v-model="code"
      :label="useRecoveryCode ? 'Herstelcode' : 'Code uit de app'"
      :inputmode="useRecoveryCode ? 'text' : 'numeric'"
      :autocomplete="useRecoveryCode ? 'off' : 'one-time-code'"
      required
      :error="codeError"
    />
    <AppButton type="submit" :busy="challenge.busy.value">Inloggen</AppButton>
    <p class="login-steps__switch">
      <AppButton variant="outline" @click="toggleRecovery">{{
        useRecoveryCode ? 'Code uit de app gebruiken' : 'Herstelcode gebruiken'
      }}</AppButton>
    </p>
  </form>
  <form v-else class="login-steps" novalidate @submit.prevent="submit">
    <NoticeMessage v-if="generalError" tone="error">{{ generalError }}</NoticeMessage>
    <template v-if="otherUser">
      <NoticeMessage tone="warning">
        Je bent in deze browser al ingelogd als {{ otherUser.name }}. Log eerst uit om met een ander account in te
        loggen.
      </NoticeMessage>
      <NoticeMessage v-if="signOut.error.value" tone="error">{{ signOut.error.value }}</NoticeMessage>
      <AppButton variant="outline" :busy="signOut.busy.value" @click="signOut.submit">Uitloggen</AppButton>
    </template>
    <EmailInput v-if="email === ''" v-model="form.email" required :error="fieldError('email')" />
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
    <slot />
  </form>
</template>

<style scoped>
.login-steps {
  display: grid;
  gap: 1rem;
}
.login-steps__switch {
  margin: 0;
  text-align: center;
}
.login-steps__intro {
  margin: 0;
  color: var(--av-muted);
}
</style>
