<script setup lang="ts">
import { onMounted, ref } from 'vue';
import {
  checkCaptchaSecret,
  getCaptchaStatus,
  type CaptchaEvent,
  type CaptchaStatus,
  type SecretCheck,
} from '@/api/captcha';
import {
  AppButton,
  DataList,
  ErrorState,
  LoadingState,
  NoticeMessage,
  formatDateTime,
  type DataColumn,
} from '@/components';

// Below the form of Toegang en beveiliging > Captcha: whether the captcha is in use, a check of the stored secret at
// Google and the last outcomes (never tokens or addresses).
const status = ref<CaptchaStatus | null>(null);
const loadError = ref<unknown>(null);
const checking = ref(false);
const check = ref<SecretCheck | null>(null);
const checkError = ref<string | null>(null);

const FORMS: Record<string, string> = {
  contact: 'Contact',
  aanmelden: 'Aanmelden',
  registreren: 'Account aanmaken',
  wachtwoord: 'Wachtwoord vergeten',
};

const columns: DataColumn<CaptchaEvent>[] = [
  { key: 'at', label: 'Tijdstip', value: (row) => formatDateTime(row.at) },
  { key: 'form', label: 'Formulier', value: (row) => FORMS[row.form] ?? 'Onbekend' },
  { key: 'label', label: 'Uitkomst', value: (row) => row.label },
  {
    key: 'score',
    label: 'Score',
    align: 'end',
    value: (row) => (row.score === null ? '–' : row.score.toFixed(1).replace('.', ',')),
  },
];

async function load(): Promise<void> {
  loadError.value = null;
  try {
    status.value = await getCaptchaStatus();
  } catch (caught) {
    loadError.value = caught;
  }
}

async function checkSecret(): Promise<void> {
  if (checking.value) return;
  checking.value = true;
  checkError.value = null;
  check.value = null;
  try {
    check.value = await checkCaptchaSecret();
  } catch (caught) {
    checkError.value = caught instanceof Error ? caught.message : 'Controleren is niet gelukt.';
  } finally {
    checking.value = false;
  }
}

onMounted(load);
defineExpose({ reload: load });
</script>

<template>
  <section class="captcha-panel" aria-labelledby="captcha-status-title">
    <h3 id="captcha-status-title" class="captcha-panel__title">Status</h3>
    <ErrorState v-if="loadError" :error="loadError" @retry="load" />
    <LoadingState v-else-if="!status" />
    <template v-else>
      <p class="captcha-panel__text">
        {{
          status.active
            ? 'De captcha is actief op de openbare formulieren.'
            : 'De captcha is niet actief: zet de schakelaar aan en vul de sitesleutel en de geheime sleutel in.'
        }}
      </p>
      <h3 class="captcha-panel__title">Geheime sleutel controleren</h3>
      <NoticeMessage v-if="check" :tone="check.result === 'ok' ? 'success' : 'error'">{{
        check.message
      }}</NoticeMessage>
      <NoticeMessage v-if="checkError" tone="error">{{ checkError }}</NoticeMessage>
      <div>
        <AppButton variant="outline" :busy="checking" @click="checkSecret">Opgeslagen sleutel controleren</AppButton>
      </div>
      <h3 class="captcha-panel__title">Laatste controles</h3>
      <DataList
        :columns="columns"
        :rows="status.recent"
        :row-key="(row) => `${row.at}-${row.form}-${row.outcome}`"
        caption="Laatste controles van de captcha"
        empty-text="Nog niets gecontroleerd"
        readonly
      />
      <p class="captcha-panel__help">Hoogstens de laatste 20, zonder tokens of IP-adressen.</p>
    </template>
  </section>
</template>

<style scoped>
.captcha-panel {
  display: grid;
  gap: 0.75rem;
}
.captcha-panel__title {
  margin: 0.5rem 0 0;
  font-size: 16px;
  color: var(--av-ink);
}
.captcha-panel__text,
.captcha-panel__help {
  margin: 0;
  color: var(--av-text);
}
.captcha-panel__help {
  font-size: 14px;
}
</style>
