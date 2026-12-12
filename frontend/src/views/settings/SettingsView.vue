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
import TestMailForm from './TestMailForm.vue';
import {
  ErrorState,
  LoadingState,
  NoticeMessage,
  PageHeader,
  SettingsForm,
  SubNav,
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
const saveError = ref<string | null>(null);
const fieldErrors = ref<Record<string, string[]>>({});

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

async function save(values: Record<string, SettingValue>, clear: string[]): Promise<void> {
  if (section.value === null || saving.value) return;
  const ticket = sectionTicket;
  saving.value = true;
  saveError.value = null;
  fieldErrors.value = {};
  try {
    const saved = await saveSettingSection(section.value.group.id, section.value.section.id, values, clear);
    showToast('Instellingen opgeslagen.');
    if (ticket === sectionTicket) section.value = saved;
  } catch (caught) {
    if (ticket !== sectionTicket) {
      showToast('Opslaan is niet gelukt.', 'error');
    } else if (caught instanceof ApiValidationError) {
      // The message of a 422 repeats the first field error; the fields show their own messages.
      fieldErrors.value = { ...caught.fieldErrors };
      saveError.value = 'Controleer de gemarkeerde velden.';
    } else {
      saveError.value = caught instanceof Error ? caught.message : 'Opslaan is niet gelukt.';
    }
  } finally {
    saving.value = false;
  }
}
</script>

<template>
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
        <SettingsForm :fields="section.fields" :errors="fieldErrors" :busy="saving" @save="save" />
        <TestMailForm v-if="section.group.id === 'e-mail' && section.section.id === 'mailserver'" />
      </template>
    </section>
  </div>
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
.settings__intro {
  margin: 0;
  color: var(--av-text);
}
@media (max-width: 1023px) {
  .settings {
    grid-template-columns: minmax(0, 1fr);
  }
}
</style>
