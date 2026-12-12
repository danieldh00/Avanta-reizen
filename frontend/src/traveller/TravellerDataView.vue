<script setup lang="ts">
import { computed, reactive, ref } from 'vue';
import { changeTravellerPassword, checkTravellerCode, requestTravellerCode, travellerExportUrl } from '@/api/traveller';
import { AppButton, ExportButton, NoticeMessage, TextInput } from '@/components';
import { formatDate } from '@/components/format';
import { useSubmit } from '@/composables/useSubmit';
import { refreshTraveller, useTraveller } from './session';

// /account/gegevens: the account facts. Sensitive actions (Excel with the account data, changing the password) open
// for 15 minutes after a code that comes by e-mail.
const traveller = useTraveller();
const code = ref('');
const codeSent = ref<string | null>(null);
const passwordChanged = ref<string | null>(null);
const form = reactive({ current_password: '', password: '', password_confirmation: '' });

const open = computed(() => {
  const until = traveller.value?.step_up_until;
  return until !== null && until !== undefined && new Date(until).getTime() > Date.now();
});

const send = useSubmit(async () => {
  codeSent.value = await requestTravellerCode();
});
const check = useSubmit(async () => {
  try {
    await checkTravellerCode(code.value);
  } finally {
    code.value = '';
  }
  await refreshTraveller();
  codeSent.value = null;
});
const change = useSubmit(async () => {
  try {
    passwordChanged.value = await changeTravellerPassword({ ...form });
  } finally {
    form.current_password = '';
    form.password = '';
    form.password_confirmation = '';
  }
});
</script>

<template>
  <section v-if="traveller" class="data">
    <p>
      E-mailadres: <strong>{{ traveller.email }}</strong><br />
      Account sinds {{ formatDate(traveller.created_at) }}
    </p>

    <div v-if="!open" class="data__card">
      <h2>Gevoelige acties openen</h2>
      <p>Voor het ophalen van je gegevens en het wijzigen van je wachtwoord vragen we een code die we e-mailen.</p>
      <NoticeMessage v-if="send.error.value" tone="error">{{ send.error.value }}</NoticeMessage>
      <NoticeMessage v-if="codeSent" tone="success">{{ codeSent }}</NoticeMessage>
      <AppButton variant="outline" :busy="send.busy.value" @click="send.submit">Code mailen</AppButton>
      <form v-if="codeSent" class="data__form" novalidate @submit.prevent="check.submit">
        <NoticeMessage v-if="check.error.value && !check.fieldError('code')" tone="error">
          {{ check.error.value }}
        </NoticeMessage>
        <TextInput
          v-model="code"
          label="Code van zes cijfers"
          inputmode="numeric"
          autocomplete="one-time-code"
          required
          :error="check.fieldError('code')"
        />
        <AppButton type="submit" :busy="check.busy.value">Code controleren</AppButton>
      </form>
    </div>

    <template v-else>
      <div class="data__card">
        <h2>Mijn gegevens ophalen</h2>
        <p>Een Excel-bestand met je account en je aanmeldingen.</p>
        <ExportButton :href="travellerExportUrl" />
      </div>
      <div class="data__card">
        <h2>Wachtwoord wijzigen</h2>
        <NoticeMessage v-if="passwordChanged" tone="success">{{ passwordChanged }}</NoticeMessage>
        <form v-else class="data__form" novalidate @submit.prevent="change.submit">
          <NoticeMessage v-if="change.error.value && Object.keys(change.fieldErrors.value).length === 0" tone="error">
            {{ change.error.value }}
          </NoticeMessage>
          <TextInput
            v-model="form.current_password"
            label="Huidig wachtwoord"
            type="password"
            autocomplete="current-password"
            required
            :error="change.fieldError('current_password')"
          />
          <TextInput
            v-model="form.password"
            label="Nieuw wachtwoord"
            type="password"
            autocomplete="new-password"
            help="Minstens 12 tekens."
            required
            :error="change.fieldError('password')"
          />
          <TextInput
            v-model="form.password_confirmation"
            label="Nieuw wachtwoord nogmaals"
            type="password"
            autocomplete="new-password"
            required
            :error="change.fieldError('password_confirmation')"
          />
          <AppButton type="submit" :busy="change.busy.value">Wachtwoord wijzigen</AppButton>
        </form>
      </div>
    </template>
  </section>
</template>

<style scoped>
.data {
  display: grid;
  gap: 1rem;
}
.data p {
  margin: 0;
}
.data__card {
  display: grid;
  gap: 0.75rem;
  padding: 1.5rem;
  border: 1px solid var(--av-line);
  border-radius: var(--av-radius-large);
  background: var(--av-surface);
}
.data__card h2 {
  margin: 0;
  font-size: 19px;
}
.data__form {
  display: grid;
  gap: 1rem;
}
</style>
