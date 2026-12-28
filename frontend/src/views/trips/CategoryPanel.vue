<script setup lang="ts">
import { computed, ref } from 'vue';
import {
  CATEGORY_ICONS,
  CATEGORY_KINDS,
  createCategory,
  deleteCategory,
  getCategory,
  KIND_LABELS,
  updateCategory,
  type CategoryDetail,
  type CategoryInput,
  type CategorySummary,
} from '@/api/categories';
import {
  ActionBar,
  AppButton,
  CheckboxInput,
  ConfirmDialog,
  ErrorState,
  LoadingState,
  NoticeMessage,
  SelectInput,
  SidePanel,
  RichTextEditor,
  TextArea,
  TextInput,
  showToast,
} from '@/components';
import { richTextPhotos } from '@/composables/richTextPhotos';
import { useSubmit } from '@/composables/useSubmit';
import { differsFromStart, useUnsavedChanges } from '@/composables/useUnsavedChanges';
import CategoryMerge from './CategoryMerge.vue';
import CategoryPhoto from './CategoryPhoto.vue';

// Side panel of Reistypes en landen: a new category (id = null) or an existing one with its photo, merge and delete.
// Saving a change sends only the changed fields; an empty slug is made from the name by the server.
const { id, categories } = defineProps<{ id: string | null; categories: readonly CategorySummary[] }>();
const emit = defineEmits<{ saved: [id: string]; removed: []; close: [] }>();

const category = ref<CategoryDetail | null>(null);
const loadError = ref<unknown>(null);
interface FormState {
  name: string;
  slug: string;
  kind: CategoryInput['kind'];
  icon: string;
  intro: string;
  body_html: string;
  sort: string;
  home: boolean;
}
const form = ref<FormState>({
  name: '',
  slug: '',
  kind: '',
  icon: '',
  intro: '',
  body_html: '',
  sort: '0',
  home: false,
});
const confirmDelete = ref(false);

const kindOptions = CATEGORY_KINDS.map((value) => ({ value, label: KIND_LABELS[value] }));
const iconOptions = CATEGORY_ICONS.map((value) => ({ value, label: value }));
const title = computed(() => (id === null ? 'Nieuwe categorie' : (category.value?.name ?? 'Categorie')));
const subtitle = computed(() => (category.value ? KIND_LABELS[category.value.kind] : undefined));

function show(loaded: CategoryDetail): void {
  category.value = loaded;
  form.value = {
    name: loaded.name,
    slug: loaded.slug,
    kind: loaded.kind,
    icon: loaded.icon,
    intro: loaded.intro,
    body_html: loaded.body_html,
    sort: String(loaded.sort_order),
    home: loaded.show_on_home,
  };
}

async function load(): Promise<void> {
  if (id === null) return;
  loadError.value = null;
  try {
    show(await getCategory(id));
  } catch (caught) {
    loadError.value = caught;
  }
}
void load();

/** The form as API input; a sort order that is no whole number goes as text, so the server names the error. */
function input(): CategoryInput {
  const sort = form.value.sort.trim();
  return {
    name: form.value.name.trim(),
    slug: form.value.slug.trim(),
    kind: form.value.kind,
    icon: form.value.icon,
    intro: form.value.intro.trim(),
    body_html: form.value.body_html.trim(),
    sort_order: /^-?\d+$/.test(sort) ? Number(sort) : sort,
    show_on_home: form.value.home,
  };
}

/** Only the fields that differ from the loaded category. */
function changes(current: CategoryDetail): Partial<CategoryInput> {
  const next = input();
  const changed: Partial<CategoryInput> = {};
  for (const key of Object.keys(next) as (keyof CategoryInput)[]) {
    if (next[key] !== current[key]) Object.assign(changed, { [key]: next[key] });
  }
  return changed;
}

const typed = differsFromStart(() => form.value);
const release = useUnsavedChanges(() =>
  category.value === null ? typed() : Object.keys(changes(category.value)).length > 0,
);

const save = useSubmit(async () => {
  const current = category.value;
  if (current === null) {
    const created = await createCategory(input());
    showToast('Categorie aangemaakt.');
    release();
    emit('saved', created.id);
    return;
  }
  const changed = changes(current);
  if (Object.keys(changed).length > 0) show(await updateCategory(current.id, changed));
  showToast('Categorie opgeslagen.');
  emit('saved', current.id);
});

/** The photo is saved at once; the texts in the form stay as typed. */
function photoChanged(updated: CategoryDetail): void {
  if (category.value) category.value = { ...category.value, image: updated.image };
}

/** This category is gone after a merge, so there is nothing left to save here. */
function merged(targetId: string): void {
  release();
  emit('saved', targetId);
}

const remove = useSubmit(async () => {
  confirmDelete.value = false;
  if (id === null) return;
  await deleteCategory(id);
  showToast('Categorie verwijderd.');
  release();
  emit('removed');
});

const error = computed(() => save.error.value ?? remove.fieldError('category') ?? remove.error.value);
</script>

<template>
  <SidePanel :title="title" :subtitle="subtitle" @close="emit('close')">
    <ErrorState v-if="loadError" :error="loadError" @retry="load" />
    <LoadingState v-else-if="id !== null && !category" />
    <div v-else class="category-panel">
      <NoticeMessage v-if="error" tone="error">{{ error }}</NoticeMessage>
      <form id="category-form" class="category-panel__form" novalidate @submit.prevent="save.submit">
        <TextInput v-model="form.name" label="Naam" required :maxlength="120" :error="save.fieldError('name')" />
        <TextInput
          v-model="form.slug"
          label="Slug"
          help="Het adres wordt /reis-categorie/<slug>/. Leeg laten maakt hem uit de naam."
          :maxlength="80"
          :error="save.fieldError('slug')"
        />
        <SelectInput
          v-model="form.kind"
          label="Soort"
          :options="kindOptions"
          placeholder="Kies een soort"
          required
          :error="save.fieldError('kind')"
        />
        <SelectInput
          v-model="form.icon"
          label="Icoon"
          :options="iconOptions"
          placeholder="Geen icoon"
          :error="save.fieldError('icon')"
        />
        <TextArea v-model="form.intro" label="Inleiding" :maxlength="2000" :error="save.fieldError('intro')" />
        <RichTextEditor
          v-model="form.body_html"
          label="Tekst"
          :photos="richTextPhotos"
          :error="save.fieldError('body_html')"
        />
        <TextInput
          v-model="form.sort"
          label="Volgorde"
          help="Lager staat eerder; gelijke volgorde gaat op naam."
          :error="save.fieldError('sort_order')"
        />
        <CheckboxInput v-model="form.home" label="Tonen op de homepage" :error="save.fieldError('show_on_home')" />
      </form>
      <template v-if="category">
        <CategoryPhoto :category="category" @changed="photoChanged" />
        <CategoryMerge :category="category" :categories="categories" @merged="merged" />
      </template>
    </div>
    <template #actions>
      <ActionBar>
        <template v-if="category" #start>
          <AppButton variant="danger" icon="trash" :busy="remove.busy.value" @click="confirmDelete = true">
            Verwijderen
          </AppButton>
        </template>
        <AppButton type="submit" form="category-form" :busy="save.busy.value">Opslaan</AppButton>
      </ActionBar>
    </template>
  </SidePanel>
  <ConfirmDialog
    :open="confirmDelete"
    title="Categorie verwijderen?"
    confirm-label="Verwijderen"
    danger
    @confirm="remove.submit"
    @cancel="confirmDelete = false"
  >
    {{ category?.name }} wordt definitief verwijderd. Hangen er foto's aan, voeg hem dan samen met een andere categorie.
  </ConfirmDialog>
</template>

<style scoped>
.category-panel,
.category-panel__form {
  display: grid;
  gap: 1rem;
}
</style>
