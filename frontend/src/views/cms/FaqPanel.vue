<script setup lang="ts">
import { computed, ref } from 'vue';
import {
  createFaq,
  deleteFaq,
  getFaq,
  sortInput,
  updateFaq,
  type FaqCategory,
  type FaqDetail,
  type FaqInput,
} from '@/api/cms';
import {
  ActionBar,
  AppButton,
  ConfirmDialog,
  ErrorState,
  LoadingState,
  NoticeMessage,
  RichTextEditor,
  SelectInput,
  SidePanel,
  TextInput,
  showToast,
} from '@/components';
import { richTextPhotos } from '@/composables/richTextPhotos';
import { useSubmit } from '@/composables/useSubmit';
import { differsFromStart, useUnsavedChanges } from '@/composables/useUnsavedChanges';

// Side panel of Veelgestelde vragen: a new question (id = null) or an existing one. The answer is formatted text;
// the server cleans it. Saving a change sends only the changed fields.
const { id, categories } = defineProps<{ id: string | null; categories: readonly FaqCategory[] }>();
const emit = defineEmits<{ saved: [id: string]; removed: []; close: [] }>();

const faq = ref<FaqDetail | null>(null);
const loadError = ref<unknown>(null);
const form = ref({ question: '', category: '', answer: '', sort: '0' });
const confirmDelete = ref(false);

const categoryOptions = computed(() => categories.map((item) => ({ value: item.id, label: item.name })));
const title = computed(() => (id === null ? 'Nieuwe vraag' : 'Vraag'));

function show(loaded: FaqDetail): void {
  faq.value = loaded;
  form.value = {
    question: loaded.question,
    category: loaded.category_id,
    answer: loaded.answer_html,
    sort: String(loaded.sort_order),
  };
}

async function load(): Promise<void> {
  if (id === null) return;
  loadError.value = null;
  try {
    show(await getFaq(id));
  } catch (caught) {
    loadError.value = caught;
  }
}
void load();

function input(): FaqInput {
  return {
    question: form.value.question.trim(),
    category_id: form.value.category,
    answer_html: form.value.answer,
    sort_order: sortInput(form.value.sort),
  };
}

function changes(current: FaqDetail): Partial<FaqInput> {
  const next = input();
  const changed: Partial<FaqInput> = {};
  for (const key of Object.keys(next) as (keyof FaqInput)[]) {
    if (next[key] !== current[key]) Object.assign(changed, { [key]: next[key] });
  }
  return changed;
}

const typed = differsFromStart(() => form.value);
const release = useUnsavedChanges(() => (faq.value === null ? typed() : Object.keys(changes(faq.value)).length > 0));

const save = useSubmit(async () => {
  const current = faq.value;
  if (current === null) {
    const created = await createFaq(input());
    showToast('Vraag aangemaakt.');
    release();
    emit('saved', created.id);
    return;
  }
  const changed = changes(current);
  if (Object.keys(changed).length > 0) show(await updateFaq(current.id, changed));
  showToast('Vraag opgeslagen.');
  emit('saved', current.id);
});

const remove = useSubmit(async () => {
  confirmDelete.value = false;
  if (id === null) return;
  await deleteFaq(id);
  showToast('Vraag verwijderd.');
  release();
  emit('removed');
});

const error = computed(() => save.error.value ?? remove.error.value);
</script>

<template>
  <SidePanel :title="title" :subtitle="faq ? `/faq/#${faq.slug}` : undefined" @close="emit('close')">
    <ErrorState v-if="loadError" :error="loadError" @retry="load" />
    <LoadingState v-else-if="id !== null && !faq" />
    <div v-else class="faq-panel">
      <NoticeMessage v-if="error" tone="error">{{ error }}</NoticeMessage>
      <NoticeMessage v-if="categories.length === 0" tone="info">
        Maak eerst een categorie aan onder Categorieën.
      </NoticeMessage>
      <form id="faq-form" class="faq-panel" novalidate @submit.prevent="save.submit">
        <TextInput
          v-model="form.question"
          label="Vraag"
          required
          :maxlength="300"
          :error="save.fieldError('question')"
        />
        <SelectInput
          v-model="form.category"
          label="Categorie"
          :options="categoryOptions"
          placeholder="Kies een categorie"
          required
          :error="save.fieldError('category_id')"
        />
        <RichTextEditor
          v-model="form.answer"
          label="Antwoord"
          :photos="richTextPhotos"
          required
          :error="save.fieldError('answer_html')"
        />
        <TextInput
          v-model="form.sort"
          label="Volgorde"
          help="Lager staat eerder binnen de categorie."
          :error="save.fieldError('sort_order')"
        />
      </form>
    </div>
    <template #actions>
      <ActionBar>
        <template v-if="faq" #start>
          <AppButton variant="danger" icon="trash" :busy="remove.busy.value" @click="confirmDelete = true">
            Verwijderen
          </AppButton>
        </template>
        <AppButton type="submit" form="faq-form" :busy="save.busy.value">Opslaan</AppButton>
      </ActionBar>
    </template>
  </SidePanel>
  <ConfirmDialog
    :open="confirmDelete"
    title="Vraag verwijderen?"
    confirm-label="Verwijderen"
    danger
    @confirm="remove.submit"
    @cancel="confirmDelete = false"
  >
    “{{ faq?.question }}” wordt definitief verwijderd van de site.
  </ConfirmDialog>
</template>

<style scoped>
.faq-panel {
  display: grid;
  gap: 1rem;
}
</style>
