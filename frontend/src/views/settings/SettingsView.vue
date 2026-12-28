<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import {
  getSettingGroups,
  getSettingSection,
  saveSettingSection,
  type SettingGroup,
  type SettingSection,
  type SettingValue,
} from '@/api/settings';
import { ApiValidationError } from '@/api/errors';
import RetentionPanel from './RetentionPanel.vue';
import TestMailForm from './TestMailForm.vue';
import CaptchaPanel from './CaptchaPanel.vue';
import {
  ConfirmDialog,
  ErrorState,
  LoadingState,
  NoticeMessage,
  PageContainer,
  PageHeader,
  SettingsForm,
  SubNav,
  TextInput,
  showToast,
  type SubNavGroup,
} from '@/components';

// Beheer > Instellingen: the groups and sections on the left, the form of the chosen section on the right. The
// section is in the URL (/app/beheer/instellingen/<group>/<section>); without one the first section opens.
const route = useRoute();
const router = useRouter();

const groups = ref<SettingGroup[] | null>(null);
const section = ref<SettingSection | null>(null);
const loadError = ref<unknown>(null);
const saving = ref(false);
// Counts saves: the panels under the form show what the saved settings do, so they load again.
const saves = ref(0);
const saveError = ref<string | null>(null);
const fieldErrors = ref<Record<string, string[]>>({});
// A setting with confirm_on that is being switched on (search engines): the save waits for the user's password.
const pending = ref<{ values: Record<string, SettingValue>; clear: string[] } | null>(null);
const password = ref('');
const passwordError = ref<string | undefined>(undefined);

const BASE = '/app/beheer/instellingen';
// Counts section changes: an answer that arrives after the user opened another section belongs to the old one and is
// ignored, so the form always matches the URL.
let sectionTicket = 0;
const param = (name: string): string => {
  const value = route.params[name];
  return typeof value === 'string' ? value : '';
};

const navGroups = computed<SubNavGroup[]>(() =>
  (groups.value ?? []).map((group) => ({
    title: group.title,
    items: group.sections.map((item) => ({ label: item.label, to: `${BASE}/${group.id}/${item.id}` })),
  })),
);

async function loadGroups(): Promise<void> {
  loadError.value = null;
  try {
    groups.value = await getSettingGroups();
  } catch (caught) {
    loadError.value = caught;
  }
}

async function loadSection(): Promise<void> {
  const first = groups.value?.[0];
  if (param('group') === '' && first?.sections[0]) {
    await router.replace(`${BASE}/${first.id}/${first.sections[0].id}`);
    return;
  }
  const ticket = ++sectionTicket;
  section.value = null;
  loadError.value = null;
  saveError.value = null;
  fieldErrors.value = {};
  try {
    const loaded = await getSettingSection(param('group'), param('section'));
    if (ticket === sectionTicket) section.value = loaded;
  } catch (caught) {
    if (ticket === sectionTicket) loadError.value = caught;
  }
}

async function load(): Promise<void> {
  if (groups.value === null) await loadGroups();
  if (groups.value !== null) await loadSection();
}

watch(() => [route.params.group, route.params.section], load, { immediate: true });

const isCaptcha = computed(() => section.value?.group.id === 'toegang' && section.value.section.id === 'captcha');

/** Whether this save switches on a setting that asks for the password first. */
function needsPassword(values: Record<string, SettingValue>): boolean {
  return (section.value?.fields ?? []).some(
    (field) => field.confirm_on === true && values[field.key] === true && field.value !== true,
  );
}

function requestSave(values: Record<string, SettingValue>, clear: string[]): void {
  if (needsPassword(values)) {
    pending.value = { values, clear };
    password.value = '';
    passwordError.value = undefined;
    return;
  }
  void save(values, clear);
}

function confirmSave(): void {
  if (pending.value === null) return;
  if (password.value === '') {
    passwordError.value = 'Vul je wachtwoord in.';
    return;
  }
  const { values, clear } = pending.value;
  pending.value = null;
  void save(values, clear, password.value);
}

async function save(values: Record<string, SettingValue>, clear: string[], confirmPassword?: string): Promise<void> {
  if (section.value === null || saving.value) return;
  const ticket = sectionTicket;
  saving.value = true;
  saveError.value = null;
  fieldErrors.value = {};
  try {
    const saved = await saveSettingSection(
      section.value.group.id,
      section.value.section.id,
      values,
      clear,
      confirmPassword,
    );
    showToast('Instellingen opgeslagen.');
    if (ticket === sectionTicket) section.value = saved;
    saves.value += 1;
  } catch (caught) {
    if (ticket !== sectionTicket) {
      showToast('Opslaan is niet gelukt.', 'error');
    } else if (caught instanceof ApiValidationError) {
      // The message of a 422 repeats the first field error; the fields show their own messages. A wrong password
      // opens the question again, with the message under the password field.
      fieldErrors.value = { ...caught.fieldErrors };
      const wrongPassword = caught.fieldErrors.password?.[0];
      if (wrongPassword !== undefined && confirmPassword !== undefined) {
        pending.value = { values, clear };
        password.value = '';
        passwordError.value = wrongPassword;
      } else {
        saveError.value = 'Controleer de gemarkeerde velden.';
      }
    } else {
      saveError.value = caught instanceof Error ? caught.message : 'Opslaan is niet gelukt.';
    }
  } finally {
    saving.value = false;
  }
}
</script>

<template>
  <PageContainer>
    <PageHeader title="Instellingen" />
    <div class="settings">
      <SubNav v-if="groups" class="settings__nav" label="Groepen van de instellingen" :groups="navGroups" />
      <section class="settings__content">
        <ErrorState v-if="loadError" :error="loadError" @retry="load" />
        <LoadingState v-else-if="!section" />
        <template v-else>
          <h2 class="settings__title">{{ section.group.title }}: {{ section.section.label }}</h2>
          <p v-if="section.section.intro" class="settings__intro">{{ section.section.intro }}</p>
          <NoticeMessage v-if="saveError" tone="error">{{ saveError }}</NoticeMessage>
          <SettingsForm :fields="section.fields" :errors="fieldErrors" :busy="saving" @save="requestSave" />
          <TestMailForm v-if="section.group.id === 'e-mail' && section.section.id === 'mailserver'" />
          <CaptchaPanel v-if="isCaptcha" :key="saves" />
          <RetentionPanel v-if="section.group.id === 'bewaartermijnen'" :key="`${section.section.id}-${saves}`" />
        </template>
      </section>
    </div>
    <ConfirmDialog
      :open="pending !== null"
      title="Bevestig met je wachtwoord"
      confirm-label="Opslaan"
      @confirm="confirmSave"
      @cancel="pending = null"
    >
      <p class="settings__confirm-text">
        Dit heeft grote gevolgen (bijv. zoekmachines nemen de site op). Vul je wachtwoord in om door te gaan.
      </p>
      <TextInput
        v-model="password"
        type="password"
        autocomplete="current-password"
        label="Wachtwoord"
        :error="passwordError"
        required
      />
    </ConfirmDialog>
  </PageContainer>
</template>

<style scoped>
.settings {
  display: grid;
  grid-template-columns: 240px minmax(0, 1fr);
  gap: 1.5rem;
  align-items: start;
}
.settings__content {
  display: grid;
  gap: 0.75rem;
  min-width: 0;
  max-width: 760px;
}
.settings__title {
  margin: 0;
  font-size: 18px;
  color: var(--av-ink);
}
.settings__intro,
.settings__confirm-text {
  margin: 0;
  color: var(--av-text);
}
@media (max-width: 1023px) {
  .settings {
    grid-template-columns: minmax(0, 1fr);
  }
}
</style>
