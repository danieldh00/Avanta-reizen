<script setup lang="ts">
import { computed, ref } from 'vue';
import { getBlockCatalog, type BlockCatalogResponse } from '@/api/blocks';
import {
  deletePage,
  discardPageDraft,
  getPage,
  publishPage,
  restorePageRevision,
  savePageDraft,
  setPageOnline,
  type PageDetail,
  type PageState,
  type PageSummary,
} from '@/api/pages';
import { previewPage } from '@/api/preview';
import {
  ActionBar,
  AppButton,
  ErrorState,
  LoadingState,
  NoticeMessage,
  PanelTabs,
  SidePanel,
  StatusBadge,
  TextInput,
  showToast,
} from '@/components';
import { usePreview } from '@/composables/usePreview';
import { useSubmit } from '@/composables/useSubmit';
import { useUnsavedChanges } from '@/composables/useUnsavedChanges';
import PageAddress from './PageAddress.vue';
import PageContent from './PageContent.vue';
import PageNew from './PageNew.vue';
import DraftDialog from './DraftDialog.vue';
import { keepDraftVersion, type DraftQuestion } from './draftQuestion';
import PageVersions from './PageVersions.vue';
import { editableCopy, stateChanged } from './pageForm';

// Side panel of Pagina's: a new page (title and address), or an existing one with its content in blocks, the texts
// for search engines, the address and the versions. Every change is saved as the concept first; "Publiceren" puts
// the concept on the site as a new version. The server refuses a change when someone else saved meanwhile (409).
const { id, pages } = defineProps<{ id: string | null; pages: readonly PageSummary[] }>();
const emit = defineEmits<{ saved: [id: string]; removed: []; close: [] }>();

const page = ref<PageDetail | null>(null);
const catalog = ref<BlockCatalogResponse | null>(null);
const form = ref<PageState | null>(null);
const loadError = ref<unknown>(null);
const tab = ref('inhoud');
const note = ref('');
const question = ref<DraftQuestion | null>(null);
const newForm = ref<InstanceType<typeof PageNew> | null>(null);

const tabs = computed(() => [
  { key: 'inhoud', label: 'Inhoud' },
  { key: 'zoekmachines', label: 'Zoekmachines' },
  { key: 'adres', label: 'Adres' },
  { key: 'versies', label: 'Versies', count: page.value?.revisions.length ?? 0 },
]);
const title = computed(() => (id === null ? 'Nieuwe pagina' : (page.value?.title ?? 'Pagina')));
const changed = computed(() => page.value !== null && form.value !== null && stateChanged(form.value, page.value));
const release = useUnsavedChanges(() => changed.value);

function show(loaded: PageDetail): void {
  page.value = loaded;
  form.value = editableCopy(loaded);
}

/** After an action outside the form: shows the new facts and leaves typed text that is not saved yet alone. */
function refresh(loaded: PageDetail): void {
  if (page.value !== null && changed.value) page.value = keepDraftVersion(loaded, page.value);
  else show(loaded);
}

/** An answer of the address or categories form: that form saved it itself. */
function changedElsewhere(loaded: PageDetail): void {
  refresh(loaded);
  emit('saved', loaded.id);
}

async function load(): Promise<void> {
  if (id === null) return;
  loadError.value = null;
  try {
    const [loaded, blocks] = await Promise.all([getPage(id), getBlockCatalog()]);
    catalog.value = blocks;
    show(loaded);
  } catch (caught) {
    loadError.value = caught;
  }
}
void load();

/** Saves the form as the concept when it changed; returns the page as it is now. */
async function saveIfChanged(current: PageDetail): Promise<PageDetail> {
  if (form.value === null || !changed.value) return current;
  const saved = await savePageDraft(current.id, current.draft_version, form.value);
  show(saved);
  return saved;
}

/** Runs an action on the loaded page, shows the answer and tells the list. */
function action(run: (current: PageDetail) => Promise<PageDetail>, message: string, after = show) {
  return useSubmit(async () => {
    const current = page.value;
    if (current === null) return;
    after(await run(current));
    showToast(message);
    emit('saved', current.id);
  });
}

const save = action((current) => saveIfChanged(current), 'Concept opgeslagen.');
const publish = action(async (current) => {
  const saved = await saveIfChanged(current);
  const published = await publishPage(saved.id, saved.draft_version, note.value.trim());
  note.value = '';
  return published;
}, 'Pagina gepubliceerd.');
/** Shows the concept on the site in a new tab; what was typed is saved as the concept first. */
const preview = usePreview(async () => {
  const current = page.value;
  if (current === null) return undefined;
  const mustSave = changed.value;
  const saved = await saveIfChanged(current);
  if (mustSave) emit('saved', saved.id);
  return previewPage(saved.id);
});
const discard = action((current) => discardPageDraft(current.id, current.draft_version), 'Concept weggegooid.');
const online = action((current) => setPageOnline(current.id, !current.published), 'Status gewijzigd.', refresh);
const restoreId = ref('');
const restore = action(
  (current) => restorePageRevision(current.id, restoreId.value, current.draft_version),
  'Versie teruggezet als concept. Publiceer om hem op de site te zetten.',
);
function restoreVersion(revisionId: string): void {
  restoreId.value = revisionId;
  if (page.value?.has_draft === true || changed.value) question.value = 'restore';
  else void restore.submit();
}

const remove = useSubmit(async () => {
  if (id === null) return;
  await deletePage(id);
  showToast('Pagina verwijderd.');
  release();
  emit('removed');
});

function confirmed(answer: DraftQuestion): void {
  question.value = null;
  void { delete: remove, discard, restore }[answer].submit();
}

const steps = [save, publish, preview, discard, online, restore, remove];
const error = computed(() => steps.map((step) => step.error.value).find((message) => message !== null) ?? null);
const busy = computed(() => steps.some((step) => step.busy.value));
const fieldError = (key: string) => save.fieldError(key) ?? publish.fieldError(key) ?? preview.fieldError(key);
</script>

<template>
  <SidePanel :title="title" :subtitle="page?.path" @close="emit('close')">
    <template v-if="page" #badge>
      <StatusBadge :tone="page.published ? 'success' : 'neutral'">{{
        page.published ? 'Online' : 'Offline'
      }}</StatusBadge>
      <StatusBadge v-if="page.has_draft" tone="warning">Concept</StatusBadge>
    </template>
    <template v-if="page" #tabs>
      <PanelTabs v-model="tab" :tabs="tabs" label="Onderdelen van de pagina" />
    </template>
    <ErrorState v-if="loadError" :error="loadError" @retry="load" />
    <PageNew v-else-if="id === null" ref="newForm" :pages="pages" @created="emit('saved', $event)" />
    <LoadingState v-else-if="!page || !form || !catalog" />
    <div v-else class="page-panel">
      <NoticeMessage v-if="error" tone="error">{{ error }}</NoticeMessage>
      <div class="page-panel__status">
        <p class="page-panel__note">
          {{
            changed
              ? 'Er zijn wijzigingen die nog niet zijn opgeslagen.'
              : page.has_draft
                ? 'Het concept staat nog niet op de site.'
                : page.published
                  ? 'De pagina staat op de site.'
                  : 'De pagina staat niet op de site.'
          }}
          <a v-if="page.published" :href="page.path" target="_blank" rel="noopener">Bekijk op de site</a>
        </p>
        <AppButton variant="outline" :busy="preview.busy.value" :disabled="busy" @click="preview.submit">
          Voorbeeld
        </AppButton>
        <AppButton v-if="page.has_draft && !changed" variant="outline" :disabled="busy" @click="question = 'discard'">
          Concept weggooien
        </AppButton>
        <AppButton
          variant="outline"
          :disabled="busy || (!page.published && !page.can_go_online)"
          @click="online.submit"
        >
          {{ page.published ? 'Offline halen' : 'Online zetten' }}
        </AppButton>
      </div>
      <form id="page-form" class="page-panel" novalidate @submit.prevent="save.submit">
        <PageContent v-if="tab === 'inhoud'" v-model="form" :page="page" :catalog="catalog" :field-error="fieldError" />
        <template v-else-if="tab === 'zoekmachines'">
          <TextInput
            v-model="form.seo_title"
            label="Titel voor zoekmachines"
            help="Leeg laten gebruikt de titel van de pagina."
            :maxlength="70"
            :error="fieldError('seo_title')"
          />
          <TextInput
            v-model="form.seo_description"
            label="Omschrijving voor zoekmachines"
            :maxlength="300"
            :error="fieldError('seo_description')"
          />
        </template>
      </form>
      <PageAddress v-if="tab === 'adres'" :page="page" :pages="pages" @changed="changedElsewhere" />
      <template v-if="tab === 'versies'">
        <TextInput v-model="note" label="Notitie bij de volgende publicatie" :maxlength="200" />
        <PageVersions :revisions="page.revisions" :busy="busy" @restore="restoreVersion" />
      </template>
    </div>
    <template #actions>
      <ActionBar>
        <template v-if="page" #start>
          <AppButton variant="danger" icon="trash" :busy="remove.busy.value" @click="question = 'delete'">
            Verwijderen
          </AppButton>
        </template>
        <AppButton v-if="id === null" type="submit" form="page-form" :busy="newForm?.busy ?? false">Aanmaken</AppButton>
        <template v-else-if="page">
          <AppButton variant="secondary" type="submit" form="page-form" :busy="save.busy.value" :disabled="!changed">
            Concept opslaan
          </AppButton>
          <AppButton
            :busy="publish.busy.value"
            :disabled="busy || (!changed && !page.has_draft)"
            @click="publish.submit"
          >
            Publiceren
          </AppButton>
        </template>
      </ActionBar>
    </template>
  </SidePanel>
  <DraftDialog
    :question="question"
    noun="Pagina"
    :has-publication="page?.can_go_online ?? false"
    @confirm="confirmed"
    @cancel="question = null"
  >
    {{ title }} wordt definitief verwijderd, met alle versies. Een pagina met subpagina's of de homepage kan niet weg.
  </DraftDialog>
</template>

<style scoped>
.page-panel {
  display: grid;
  gap: 1rem;
}
.page-panel__status {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.5rem;
  padding-bottom: 1rem;
  border-bottom: 1px solid var(--av-line);
}
.page-panel__note {
  flex: 1 1 12rem;
  color: var(--av-muted);
  font-size: 14px;
}
</style>
