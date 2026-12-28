<script setup lang="ts">
import { computed, ref } from 'vue';
import { createGuide, deleteGuide, getGuide, updateGuide, type GuideDetail, type GuideInput } from '@/api/guides';
import {
  ActionBar,
  AppButton,
  CheckboxInput,
  ConfirmDialog,
  ErrorState,
  LoadingState,
  NoticeMessage,
  RichTextEditor,
  SidePanel,
  TextArea,
  TextInput,
  showToast,
} from '@/components';
import { richTextPhotos } from '@/composables/richTextPhotos';
import { useSubmit } from '@/composables/useSubmit';
import { differsFromStart, useUnsavedChanges } from '@/composables/useUnsavedChanges';
import GuidePhotos from './GuidePhotos.vue';

// Side panel of Reisleiders: a new guide (id = null: first name and address only) or an existing one with the
// profile, the photos and the gallery. Saving a change sends only the changed fields; an empty address is made from
// the first name by the server.
const { id } = defineProps<{ id: string | null }>();
const emit = defineEmits<{ saved: [id: string]; removed: []; close: [] }>();

type FormState = Omit<GuideInput, 'sort_order'> & { sort: string };
const EMPTY: FormState = {
  name: '',
  surname: '',
  slug: '',
  city: '',
  since: '',
  quote: '',
  intro: '',
  body_html: '',
  gallery_title: '',
  gallery_subtitle: '',
  published: false,
  sort: '0',
};
const TEXT_KEYS = Object.keys(EMPTY).filter((key) => key !== 'sort' && key !== 'published') as (keyof Omit<
  FormState,
  'sort' | 'published'
>)[];

const guide = ref<GuideDetail | null>(null);
// What the form was filled from: the diff on save compares against this, not against `guide`, which a photo change
// refreshes. Otherwise a text another user changed in between would look edited here and be written back.
const baseline = ref<GuideDetail | null>(null);
const loadError = ref<unknown>(null);
const form = ref<FormState>({ ...EMPTY });
const confirmDelete = ref(false);
const photosSaving = ref(false);

const title = computed(() =>
  id === null ? 'Nieuwe reisleider' : guide.value ? `${guide.value.name} ${guide.value.surname}`.trim() : 'Reisleider',
);
const subtitle = computed(() => (guide.value ? `/reisleider/${guide.value.slug}/` : undefined));

function show(loaded: GuideDetail): void {
  guide.value = loaded;
  baseline.value = loaded;
  const next: FormState = { ...EMPTY, published: loaded.published, sort: String(loaded.sort_order) };
  for (const key of TEXT_KEYS) next[key] = loaded[key];
  form.value = next;
}

async function load(): Promise<void> {
  if (id === null) return;
  loadError.value = null;
  try {
    show(await getGuide(id));
  } catch (caught) {
    loadError.value = caught;
  }
}
void load();

/** Only the fields that differ from what the form was filled from; a sort order that is no whole number goes as text. */
function changes(current: GuideDetail): Partial<GuideInput> {
  const changed: Partial<GuideInput> = {};
  for (const key of TEXT_KEYS) {
    const value = form.value[key].trim();
    if (value !== current[key]) changed[key] = value;
  }
  if (form.value.published !== current.published) changed.published = form.value.published;
  const sort = form.value.sort.trim();
  const sortOrder = /^-?\d+$/.test(sort) ? Number(sort) : sort;
  if (sortOrder !== current.sort_order) changed.sort_order = sortOrder;
  return changed;
}

const typed = differsFromStart(() => form.value);
const release = useUnsavedChanges(() =>
  baseline.value === null ? typed() : Object.keys(changes(baseline.value)).length > 0,
);

const save = useSubmit(async () => {
  const current = guide.value;
  if (current === null) {
    const created = await createGuide({ name: form.value.name.trim(), slug: form.value.slug.trim() });
    showToast('Reisleider aangemaakt.');
    release();
    emit('saved', created.id);
    return;
  }
  const changed = changes(baseline.value ?? current);
  if (Object.keys(changed).length > 0) show(await updateGuide(current.id, changed, current.updated_at));
  showToast('Reisleider opgeslagen.');
  emit('saved', current.id);
});

const remove = useSubmit(async () => {
  confirmDelete.value = false;
  if (id === null) return;
  await deleteGuide(id);
  showToast('Reisleider verwijderd.');
  release();
  emit('removed');
});

const error = computed(() => save.error.value ?? remove.error.value);
</script>

<template>
  <SidePanel :title="title" :subtitle="subtitle" @close="emit('close')">
    <ErrorState v-if="loadError" :error="loadError" @retry="load" />
    <LoadingState v-else-if="id !== null && !guide" />
    <div v-else class="guide-panel">
      <NoticeMessage v-if="error" tone="error">{{ error }}</NoticeMessage>
      <form id="guide-form" class="guide-panel__form" novalidate @submit.prevent="save.submit">
        <TextInput v-model="form.name" label="Voornaam" required :maxlength="120" :error="save.fieldError('name')" />
        <TextInput
          v-if="guide"
          v-model="form.surname"
          label="Achternaam"
          :maxlength="120"
          :error="save.fieldError('surname')"
        />
        <TextInput
          v-model="form.slug"
          label="Adres"
          help="De pagina wordt /reisleider/<adres>/. Leeg laten maakt het uit de voornaam."
          :maxlength="80"
          :error="save.fieldError('slug')"
        />
        <template v-if="guide">
          <CheckboxInput v-model="form.published" label="Online op de site" :error="save.fieldError('published')" />
          <TextInput v-model="form.city" label="Woonplaats" :maxlength="120" :error="save.fieldError('city')" />
          <TextInput
            v-model="form.since"
            label="Reisleider sinds"
            help="Een jaartal, bijvoorbeeld 2015."
            :maxlength="4"
            :error="save.fieldError('since')"
          />
          <TextInput v-model="form.quote" label="Citaat" :maxlength="400" :error="save.fieldError('quote')" />
          <TextArea v-model="form.intro" label="Inleiding" :maxlength="1000" :error="save.fieldError('intro')" />
          <RichTextEditor
            v-model="form.body_html"
            label="Tekst"
            :photos="richTextPhotos"
            :error="save.fieldError('body_html')"
          />
          <TextInput
            v-model="form.sort"
            label="Volgorde"
            help="Lager staat eerder op de site; gelijke volgorde gaat op naam."
            :error="save.fieldError('sort_order')"
          />
          <TextInput
            v-model="form.gallery_title"
            label="Titel van de galerij"
            :maxlength="120"
            :error="save.fieldError('gallery_title')"
          />
          <TextInput
            v-model="form.gallery_subtitle"
            label="Ondertitel van de galerij"
            :maxlength="120"
            :error="save.fieldError('gallery_subtitle')"
          />
        </template>
      </form>
      <GuidePhotos
        v-if="guide"
        v-model:saving="photosSaving"
        :guide="guide"
        :locked="save.busy.value"
        @changed="guide = $event"
      />
    </div>
    <template #actions>
      <ActionBar>
        <template v-if="guide" #start>
          <AppButton variant="danger" icon="trash" :busy="remove.busy.value" @click="confirmDelete = true">
            Verwijderen
          </AppButton>
        </template>
        <AppButton type="submit" form="guide-form" :busy="save.busy.value || photosSaving">Opslaan</AppButton>
      </ActionBar>
    </template>
  </SidePanel>
  <ConfirmDialog
    :open="confirmDelete"
    title="Reisleider verwijderen?"
    confirm-label="Verwijderen"
    danger
    @confirm="remove.submit"
    @cancel="confirmDelete = false"
  >
    {{ title }} wordt definitief verwijderd. De foto's blijven in de fotobibliotheek.
  </ConfirmDialog>
</template>

<style scoped>
.guide-panel,
.guide-panel__form {
  display: grid;
  gap: 1rem;
}
</style>
