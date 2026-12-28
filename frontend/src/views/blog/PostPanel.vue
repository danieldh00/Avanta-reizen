<script setup lang="ts">
import { computed, ref } from 'vue';
import { getBlockCatalog, type BlockCatalogResponse } from '@/api/blocks';
import {
  deletePost,
  discardPostDraft,
  getPost,
  publishPost,
  restorePostRevision,
  savePostDraft,
  setPostOnline,
  type PostDetail,
} from '@/api/posts';
import { previewPost } from '@/api/preview';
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
import DraftDialog from '../pages/DraftDialog.vue';
import { keepDraftVersion, type DraftQuestion } from '../pages/draftQuestion';
import PageVersions from '../pages/PageVersions.vue';
import PostAddress from './PostAddress.vue';
import PostContent from './PostContent.vue';
import PostDetails from './PostDetails.vue';
import PostNew from './PostNew.vue';
import { postChanged, postForm, postInput, type PostForm } from './postForm';

// Side panel of Blog: a new post (title and address), or an existing one with its content in blocks, categories and
// tags, the texts for search engines, the address and the versions. Every change of the content is saved as the
// concept first; "Publiceren" puts the concept on the site (or schedules it) as a new version. The server refuses a
// change when someone else saved meanwhile (409).
const { id } = defineProps<{ id: string | null }>();
const emit = defineEmits<{ saved: [id: string]; removed: []; close: [] }>();

const post = ref<PostDetail | null>(null);
const catalog = ref<BlockCatalogResponse | null>(null);
const form = ref<PostForm | null>(null);
const loadError = ref<unknown>(null);
const tab = ref('inhoud');
const note = ref('');
const question = ref<DraftQuestion | null>(null);
const newForm = ref<InstanceType<typeof PostNew> | null>(null);

const tabs = computed(() => [
  { key: 'inhoud', label: 'Inhoud' },
  { key: 'kenmerken', label: 'Kenmerken' },
  { key: 'zoekmachines', label: 'Zoekmachines' },
  { key: 'adres', label: 'Adres' },
  { key: 'versies', label: 'Versies', count: post.value?.revisions.length ?? 0 },
]);
const title = computed(() => (id === null ? 'Nieuw bericht' : (post.value?.title ?? 'Bericht')));
const changed = computed(() => post.value !== null && form.value !== null && postChanged(form.value, post.value));
const release = useUnsavedChanges(() => changed.value);

function show(loaded: PostDetail): void {
  post.value = loaded;
  form.value = postForm(loaded);
}

/** After an action outside the form: shows the new facts and leaves typed text that is not saved yet alone. */
function refresh(loaded: PostDetail): void {
  if (post.value !== null && changed.value) post.value = keepDraftVersion(loaded, post.value);
  else show(loaded);
}

/** An answer of the address or categories form: that form saved it itself. */
function changedElsewhere(loaded: PostDetail): void {
  refresh(loaded);
  emit('saved', loaded.id);
}

async function load(): Promise<void> {
  if (id === null) return;
  loadError.value = null;
  try {
    const [loaded, blocks] = await Promise.all([getPost(id), getBlockCatalog()]);
    catalog.value = blocks;
    show(loaded);
  } catch (caught) {
    loadError.value = caught;
  }
}
void load();

/** Saves the form as the concept when it changed; returns the post as it is now. */
async function saveIfChanged(current: PostDetail): Promise<PostDetail> {
  if (form.value === null || !changed.value) return current;
  const saved = await savePostDraft(current.id, current.draft_version, postInput(form.value));
  show(saved);
  return saved;
}

/** Runs an action on the loaded post, shows the answer and tells the list. */
function action(run: (current: PostDetail) => Promise<PostDetail>, message: string, after = show) {
  return useSubmit(async () => {
    const current = post.value;
    if (current === null) return;
    after(await run(current));
    showToast(message);
    emit('saved', current.id);
  });
}

const save = action((current) => saveIfChanged(current), 'Concept opgeslagen.');
const publish = action(async (current) => {
  const saved = await saveIfChanged(current);
  const published = await publishPost(saved.id, saved.draft_version, note.value.trim());
  note.value = '';
  return published;
}, 'Bericht gepubliceerd.');
/** Shows the concept on the site in a new tab; what was typed is saved as the concept first. */
const preview = usePreview(async () => {
  const current = post.value;
  if (current === null) return undefined;
  const mustSave = changed.value;
  const saved = await saveIfChanged(current);
  if (mustSave) emit('saved', saved.id);
  return previewPost(saved.id);
});
const discard = action((current) => discardPostDraft(current.id, current.draft_version), 'Concept weggegooid.');
const online = action((current) => setPostOnline(current.id, !current.published), 'Status gewijzigd.', refresh);
const restoreId = ref('');
const restore = action(
  (current) => restorePostRevision(current.id, restoreId.value, current.draft_version),
  'Versie teruggezet als concept. Publiceer om hem op de site te zetten.',
);
function restoreVersion(revisionId: string): void {
  restoreId.value = revisionId;
  if (post.value?.has_draft === true || changed.value) question.value = 'restore';
  else void restore.submit();
}

const remove = useSubmit(async () => {
  if (id === null) return;
  await deletePost(id);
  showToast('Bericht verwijderd.');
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
  <SidePanel :title="title" :subtitle="post ? `/${post.slug}/` : undefined" @close="emit('close')">
    <template v-if="post" #badge>
      <StatusBadge :tone="post.scheduled ? 'info' : post.published ? 'success' : 'neutral'">{{
        post.scheduled ? 'Ingepland' : post.published ? 'Online' : 'Offline'
      }}</StatusBadge>
      <StatusBadge v-if="post.has_draft" tone="warning">Concept</StatusBadge>
    </template>
    <template v-if="post" #tabs>
      <PanelTabs v-model="tab" :tabs="tabs" label="Onderdelen van het bericht" />
    </template>
    <ErrorState v-if="loadError" :error="loadError" @retry="load" />
    <PostNew v-else-if="id === null" ref="newForm" @created="emit('saved', $event)" />
    <LoadingState v-else-if="!post || !form || !catalog" />
    <div v-else class="post-panel">
      <NoticeMessage v-if="error" tone="error">{{ error }}</NoticeMessage>
      <div class="post-panel__status">
        <p class="post-panel__note">
          {{
            changed
              ? 'Er zijn wijzigingen die nog niet zijn opgeslagen.'
              : post.has_draft
                ? 'Het concept staat nog niet op de site.'
                : post.scheduled
                  ? 'Het bericht is ingepland en verschijnt op de publicatiedatum.'
                  : post.published
                    ? 'Het bericht staat op de site.'
                    : 'Het bericht staat niet op de site.'
          }}
          <a v-if="post.published && !post.scheduled" :href="`/${post.slug}/`" target="_blank" rel="noopener"
            >Bekijk op de site</a
          >
        </p>
        <AppButton variant="outline" :busy="preview.busy.value" :disabled="busy" @click="preview.submit">
          Voorbeeld
        </AppButton>
        <AppButton v-if="post.has_draft && !changed" variant="outline" :disabled="busy" @click="question = 'discard'">
          Concept weggooien
        </AppButton>
        <AppButton
          variant="outline"
          :disabled="busy || (!post.published && !post.can_go_online)"
          @click="online.submit"
        >
          {{ post.published ? 'Offline halen' : 'Online zetten' }}
        </AppButton>
      </div>
      <form id="post-form" class="post-panel" novalidate @submit.prevent="save.submit">
        <PostContent v-if="tab === 'inhoud'" v-model="form" :post="post" :catalog="catalog" :field-error="fieldError" />
        <template v-else-if="tab === 'zoekmachines'">
          <TextInput
            v-model="form.seo_title"
            label="Titel voor zoekmachines"
            help="Leeg laten gebruikt de titel van het bericht."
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
      <PostDetails v-if="tab === 'kenmerken'" :post="post" @changed="changedElsewhere" />
      <PostAddress v-if="tab === 'adres'" :post="post" @changed="changedElsewhere" />
      <template v-if="tab === 'versies'">
        <TextInput v-model="note" label="Notitie bij de volgende publicatie" :maxlength="200" />
        <PageVersions :revisions="post.revisions" :busy="busy" @restore="restoreVersion" />
      </template>
    </div>
    <template #actions>
      <ActionBar>
        <template v-if="post" #start>
          <AppButton variant="danger" icon="trash" :busy="remove.busy.value" @click="question = 'delete'">
            Verwijderen
          </AppButton>
        </template>
        <AppButton v-if="id === null" type="submit" form="post-form" :busy="newForm?.busy ?? false">Aanmaken</AppButton>
        <template v-else-if="post">
          <AppButton variant="secondary" type="submit" form="post-form" :busy="save.busy.value" :disabled="!changed">
            Concept opslaan
          </AppButton>
          <AppButton
            :busy="publish.busy.value"
            :disabled="busy || (!changed && !post.has_draft)"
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
    noun="Bericht"
    :has-publication="post?.can_go_online ?? false"
    @confirm="confirmed"
    @cancel="question = null"
  >
    {{ title }} wordt definitief verwijderd, met alle versies. Bezoekers van het adres komen daarna op het blogoverzicht
    uit.
  </DraftDialog>
</template>

<style scoped>
.post-panel {
  display: grid;
  gap: 1rem;
}
.post-panel__status {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.5rem;
  padding-bottom: 1rem;
  border-bottom: 1px solid var(--av-line);
}
.post-panel__note {
  flex: 1 1 12rem;
  color: var(--av-muted);
  font-size: 14px;
}
</style>
