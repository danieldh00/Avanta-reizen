<script setup lang="ts">
import { computed, ref } from 'vue';
import {
  createPostTerm,
  deletePostTerm,
  getPostTerm,
  POST_TERM_KINDS,
  POST_TERM_LABELS,
  setPostTermImage,
  sortInput,
  updatePostTerm,
  type PostTermDetail,
  type PostTermInput,
  type PostTermKind,
} from '@/api/cms';
import {
  ActionBar,
  AppButton,
  ConfirmDialog,
  ErrorState,
  LoadingState,
  NoticeMessage,
  SelectInput,
  SidePanel,
  TextArea,
  TextInput,
  showToast,
} from '@/components';
import { useSubmit } from '@/composables/useSubmit';
import PhotoSection from './PhotoSection.vue';

// Side panel of Blogcategorieën en tags: a new term (id = null, kind chosen once) or an existing one with its photo.
// An empty slug is made from the name by the server; a changed slug changes the address on the site.
const { id, defaultKind } = defineProps<{ id: string | null; defaultKind: PostTermKind }>();
const emit = defineEmits<{ saved: [id: string]; removed: []; close: [] }>();

const term = ref<PostTermDetail | null>(null);
const loadError = ref<unknown>(null);
interface FormState {
  kind: PostTermKind | '';
  name: string;
  slug: string;
  intro: string;
  sort: string;
}
const form = ref<FormState>({ kind: defaultKind, name: '', slug: '', intro: '', sort: '0' });
const confirmDelete = ref(false);
const kindOptions = POST_TERM_KINDS.map((value) => ({ value, label: POST_TERM_LABELS[value] }));

function show(loaded: PostTermDetail): void {
  term.value = loaded;
  form.value = {
    kind: loaded.kind,
    name: loaded.name,
    slug: loaded.slug,
    intro: loaded.intro,
    sort: String(loaded.sort_order),
  };
}

/** The photo is saved at once; the texts in the form stay as typed. */
function photoChanged(updated: PostTermDetail): void {
  if (term.value) term.value = { ...term.value, image: updated.image };
}

async function load(): Promise<void> {
  if (id === null) return;
  loadError.value = null;
  try {
    show(await getPostTerm(id));
  } catch (caught) {
    loadError.value = caught;
  }
}
void load();

function input(): PostTermInput {
  return {
    kind: form.value.kind,
    name: form.value.name.trim(),
    slug: form.value.slug.trim(),
    intro: form.value.intro.trim(),
    sort_order: sortInput(form.value.sort),
  };
}

const save = useSubmit(async () => {
  const current = term.value;
  if (current === null) {
    const created = await createPostTerm(input());
    showToast(`${POST_TERM_LABELS[created.kind]} aangemaakt.`);
    emit('saved', created.id);
    return;
  }
  const { name, slug, intro, sort_order } = input();
  show(await updatePostTerm(current.id, { name, slug, intro, sort_order }));
  showToast(`${POST_TERM_LABELS[current.kind]} opgeslagen.`);
  emit('saved', current.id);
});

const remove = useSubmit(async () => {
  confirmDelete.value = false;
  if (id === null) return;
  await deletePostTerm(id);
  showToast('Verwijderd.');
  emit('removed');
});

const saveImage = (mediaId: string | null) => setPostTermImage(term.value?.id ?? '', mediaId);
const title = computed(() => term.value?.name ?? `Nieuwe ${POST_TERM_LABELS[defaultKind].toLowerCase()}`);
const error = computed(() => save.error.value ?? remove.error.value);
</script>

<template>
  <SidePanel :title="title" :subtitle="term?.path" @close="emit('close')">
    <ErrorState v-if="loadError" :error="loadError" @retry="load" />
    <LoadingState v-else-if="id !== null && !term" />
    <div v-else class="post-term-panel">
      <NoticeMessage v-if="error" tone="error">{{ error }}</NoticeMessage>
      <form id="post-term-form" class="post-term-panel" novalidate @submit.prevent="save.submit">
        <SelectInput
          v-if="!term"
          v-model="form.kind"
          label="Soort"
          :options="kindOptions"
          required
          :error="save.fieldError('kind')"
        />
        <TextInput v-model="form.name" label="Naam" required :maxlength="100" :error="save.fieldError('name')" />
        <TextInput
          v-model="form.slug"
          label="Slug"
          help="Het adres op de site. Leeg laten maakt hem uit de naam."
          :maxlength="80"
          :error="save.fieldError('slug')"
        />
        <TextArea v-model="form.intro" label="Inleiding" :maxlength="1000" :error="save.fieldError('intro')" />
        <TextInput
          v-model="form.sort"
          label="Volgorde"
          help="Lager staat eerder."
          :error="save.fieldError('sort_order')"
        />
      </form>
      <PhotoSection v-if="term" :image="term.image" :save="saveImage" @changed="photoChanged" />
    </div>
    <template #actions>
      <ActionBar>
        <template v-if="term" #start>
          <AppButton variant="danger" icon="trash" :busy="remove.busy.value" @click="confirmDelete = true">
            Verwijderen
          </AppButton>
        </template>
        <AppButton type="submit" form="post-term-form" :busy="save.busy.value">Opslaan</AppButton>
      </ActionBar>
    </template>
  </SidePanel>
  <ConfirmDialog
    :open="confirmDelete"
    title="Verwijderen?"
    confirm-label="Verwijderen"
    danger
    @confirm="remove.submit"
    @cancel="confirmDelete = false"
  >
    {{ term?.name }} wordt definitief verwijderd; berichten verliezen deze
    {{ term ? POST_TERM_LABELS[term.kind].toLowerCase() : '' }}.
  </ConfirmDialog>
</template>

<style scoped>
.post-term-panel {
  display: grid;
  gap: 1rem;
}
</style>
