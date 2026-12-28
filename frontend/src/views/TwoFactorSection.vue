<script setup lang="ts">
import { computed, ref } from 'vue';
import {
  confirmPassword,
  confirmTwoFactor,
  disableTwoFactor,
  passwordRecentlyConfirmed,
  recoveryCodes,
  regenerateRecoveryCodes,
  startTwoFactor,
  svgDataUrl,
  twoFactorSetup,
} from '@/api/two-factor';
import { ApiError } from '@/api/errors';
import { AppButton, ConfirmDialog, NoticeMessage, showToast, TextInput } from '@/components';
import { useSubmit } from '@/composables/useSubmit';
import { setSessionTwoFactor, useSession } from '@/session';

// Mijn account > Tweestapsverificatie: switching it on (password, QR code, first code, recovery codes), showing or
// renewing the recovery codes and switching it off. Every change first asks the password, unless it was given in
// the last 15 minutes (the server checks that too).
type Step = 'idle' | 'password' | 'setup' | 'codes';
type Action = 'enable' | 'confirm' | 'show-codes' | 'new-codes' | 'disable';

const { user } = useSession();
const enabled = computed(() => user.value?.two_factor_enabled ?? false);
const required = computed(() => user.value?.two_factor_required ?? false);

const step = ref<Step>('idle');
const pending = ref<Action | null>(null);
const password = ref('');
const code = ref('');
const setup = ref<{ image: string; secret: string } | null>(null);
const codes = ref<string[]>([]);
const confirmDisable = ref(false);

/** Starts an action: straight away when the password was confirmed recently, otherwise after the password step. */
const begin = useSubmit(async () => {
  if (await passwordRecentlyConfirmed()) await run();
  else step.value = 'password';
});

const submitPassword = useSubmit(async () => {
  try {
    await confirmPassword(password.value);
  } finally {
    password.value = '';
  }
  await run();
});

const submitCode = useSubmit(async () => {
  try {
    await confirmTwoFactor(code.value);
  } catch (caught) {
    // 423: the password was given too long ago. Ask it again and come back to the same QR code.
    if (caught instanceof ApiError && caught.status === 423) {
      code.value = '';
      pending.value = 'confirm';
      step.value = 'password';
      return;
    }
    throw caught;
  }
  code.value = '';
  setup.value = null;
  setSessionTwoFactor(true);
  codes.value = await recoveryCodes();
  step.value = 'codes';
  showToast('Tweestapsverificatie staat aan');
});

function start(action: Action): void {
  pending.value = action;
  void begin.submit();
}

async function run(): Promise<void> {
  const action = pending.value;
  if (action === 'enable') {
    await startTwoFactor();
    const loaded = await twoFactorSetup();
    setup.value = { image: svgDataUrl(loaded.svg), secret: loaded.secret };
    step.value = 'setup';
  } else if (action === 'confirm') {
    step.value = 'setup';
  } else if (action === 'show-codes' || action === 'new-codes') {
    codes.value = action === 'new-codes' ? await regenerateRecoveryCodes() : await recoveryCodes();
    step.value = 'codes';
  } else if (action === 'disable') {
    await disableTwoFactor();
    setSessionTwoFactor(false);
    step.value = 'idle';
    showToast('Tweestapsverificatie staat uit');
  }
}

function cancel(): void {
  step.value = 'idle';
  pending.value = null;
  password.value = '';
  code.value = '';
  setup.value = null;
}

function finishCodes(): void {
  codes.value = [];
  step.value = 'idle';
}

function disable(): void {
  confirmDisable.value = false;
  start('disable');
}

const codeError = computed(() => (submitCode.fieldError('code') === undefined ? submitCode.error.value : null));
const generalError = computed(() => begin.error.value ?? submitPassword.error.value ?? codeError.value ?? null);
</script>

<template>
  <section class="two-factor" aria-labelledby="two-factor-title">
    <h2 id="two-factor-title">Tweestapsverificatie</h2>
    <NoticeMessage v-if="required && !enabled" tone="warning">
      Tweestapsverificatie is verplicht voor jouw account. Zet het hieronder aan; daarna kun je het CRM weer gebruiken.
    </NoticeMessage>
    <NoticeMessage v-if="generalError && !submitPassword.fieldError('password')" tone="error">{{
      generalError
    }}</NoticeMessage>

    <form v-if="step === 'password'" class="two-factor__form" novalidate @submit.prevent="submitPassword.submit">
      <p>Bevestig eerst je wachtwoord.</p>
      <TextInput
        v-model="password"
        label="Wachtwoord"
        type="password"
        autocomplete="current-password"
        required
        :error="submitPassword.fieldError('password')"
      />
      <div class="two-factor__buttons">
        <AppButton variant="secondary" @click="cancel">Annuleren</AppButton>
        <AppButton type="submit" :busy="submitPassword.busy.value">Doorgaan</AppButton>
      </div>
    </form>

    <form v-else-if="step === 'setup' && setup" class="two-factor__form" novalidate @submit.prevent="submitCode.submit">
      <p>
        Scan de QR-code met een authenticator-app (bijvoorbeeld Microsoft Authenticator of Google Authenticator) en vul
        de code van zes cijfers in die de app toont.
      </p>
      <img class="two-factor__qr" :src="setup.image" alt="QR-code voor de authenticator-app" width="192" height="192" />
      <p class="two-factor__help">
        Kun je niet scannen? Vul dan deze sleutel in de app in:
        <code class="two-factor__secret">{{ setup.secret }}</code>
      </p>
      <TextInput
        v-model="code"
        label="Code uit de app"
        inputmode="numeric"
        autocomplete="one-time-code"
        required
        :error="submitCode.fieldError('code')"
      />
      <div class="two-factor__buttons">
        <AppButton variant="secondary" @click="cancel">Annuleren</AppButton>
        <AppButton type="submit" :busy="submitCode.busy.value">Bevestigen</AppButton>
      </div>
    </form>

    <div v-else-if="step === 'codes'" class="two-factor__form">
      <p>
        Bewaar deze herstelcodes op een veilige plek, bijvoorbeeld in een wachtwoordkluis. Ben je je telefoon kwijt, dan
        log je met één van deze codes in. Elke code werkt één keer.
      </p>
      <ul class="two-factor__codes">
        <li v-for="recovery in codes" :key="recovery">
          <code>{{ recovery }}</code>
        </li>
      </ul>
      <div><AppButton @click="finishCodes">Ik heb ze bewaard</AppButton></div>
    </div>

    <template v-else-if="enabled">
      <p>Tweestapsverificatie staat aan. Na je wachtwoord vraagt het CRM een code uit je authenticator-app.</p>
      <div class="two-factor__buttons two-factor__buttons--start">
        <AppButton
          variant="secondary"
          :busy="begin.busy.value && pending === 'show-codes'"
          @click="start('show-codes')"
        >
          Herstelcodes tonen
        </AppButton>
        <AppButton variant="secondary" :busy="begin.busy.value && pending === 'new-codes'" @click="start('new-codes')">
          Nieuwe herstelcodes
        </AppButton>
        <AppButton v-if="!required" variant="danger" @click="confirmDisable = true">Uitzetten</AppButton>
      </div>
    </template>

    <template v-else>
      <p>
        Met tweestapsverificatie is een geraden of gelekt wachtwoord niet genoeg om in te loggen: het CRM vraagt dan ook
        een code uit een authenticator-app op je telefoon.
      </p>
      <div>
        <AppButton :busy="begin.busy.value" @click="start('enable')">Tweestapsverificatie aanzetten</AppButton>
      </div>
    </template>

    <ConfirmDialog
      :open="confirmDisable"
      title="Tweestapsverificatie uitzetten?"
      confirm-label="Uitzetten"
      danger
      @confirm="disable"
      @cancel="confirmDisable = false"
    >
      Daarna is alleen je wachtwoord nodig om in te loggen. Je herstelcodes werken niet meer.
    </ConfirmDialog>
  </section>
</template>

<style scoped>
.two-factor,
.two-factor__form {
  display: grid;
  gap: 0.75rem;
}
.two-factor h2 {
  margin: 0;
  font-size: 1.125rem;
}
.two-factor p {
  margin: 0;
}
.two-factor__help {
  color: var(--av-muted);
}
.two-factor__secret {
  overflow-wrap: anywhere;
  color: var(--av-ink);
}
.two-factor__qr {
  width: 192px;
  height: 192px;
  padding: 0.5rem;
  border: 1px solid var(--av-line);
  border-radius: var(--av-radius);
  background: #fff;
}
.two-factor__codes {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(11rem, 1fr));
  gap: 0.4rem 1rem;
  margin: 0;
  padding: 0;
  list-style: none;
}
.two-factor__buttons {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 0.5rem;
}
.two-factor__buttons--start {
  justify-content: flex-start;
}
</style>
