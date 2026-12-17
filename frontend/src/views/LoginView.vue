<script setup lang="ts">
import { computed, reactive, ref } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import { login } from '@/api/auth';
import { completeLogin } from '@/api/two-factor';
import { AppButton, CheckboxInput, EmailInput, NoticeMessage, TextInput } from '@/components';
import { useSubmit } from '@/composables/useSubmit';
import { safeRedirect } from '@/router/safe-redirect';
import { clearSession, ensureSession } from '@/session';

// Login screen of the CRM, Beheer and the traveller account. After logging in the user goes back to the page they
// wanted (?terug=), but only to a path on this site. With two-factor authentication a second step asks the code
// from the authenticator app, or a recovery code.
const route = useRoute();
const router = useRouter();
const form = reactive({ email: '', password: '', remember: false });
const twoFactorStep = ref(false);
const useRecoveryCode = ref(false);
const code = ref('');

async function enter(): Promise<void> {
  clearSession();
  await ensureSession();
  // Without a return path the user lands on the CRM overview, not on the placeholder start page.
  await router.replace(safeRedirect(route.query.terug, '/app'));
}

const { busy, error, fieldErrors, fieldError, submit } = useSubmit(async () => {
  let needsCode: boolean;
  try {
    needsCode = await login(form);
  } finally {
    // Wrong or right: the password never stays in memory longer than needed.
    form.password = '';
  }
  if (needsCode) twoFactorStep.value = true;
  else await enter();
});

const challenge = useSubmit(async () => {
  try {
    await completeLogin(useRecoveryCode.value ? { recoveryCode: code.value } : { code: code.value });
  } finally {
    code.value = '';
  }
  await enter();
});

function toggleRecovery(): void {
  useRecoveryCode.value = !useRecoveryCode.value;
  code.value = '';
}

// A 422 shows its messages next to the fields (wrong credentials under the e-mail address); anything else, such as
// too many attempts or no connection, above the form.
const generalError = computed(() => (Object.keys(fieldErrors.value).length === 0 ? error.value : null));
const codeError = computed(() => challenge.fieldError('code') ?? challenge.fieldError('recovery_code'));
const challengeError = computed(() => (codeError.value === undefined ? challenge.error.value : null));
</script>

<template>
  <main class="login">
    <form v-if="twoFactorStep" class="login__card" novalidate @submit.prevent="challenge.submit">
      <p class="login__brand">Avanta Reizen</p>
      <h1 class="login__title">Tweestapsverificatie</h1>
      <p class="login__intro">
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
      <p class="login__forgot">
        <AppButton variant="outline" @click="toggleRecovery">{{
          useRecoveryCode ? 'Code uit de app gebruiken' : 'Herstelcode gebruiken'
        }}</AppButton>
      </p>
    </form>
    <form v-else class="login__card" novalidate @submit.prevent="submit">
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
.login__intro {
  margin: 0;
  color: var(--av-muted);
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
