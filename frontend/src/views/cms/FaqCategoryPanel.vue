<script setup lang="ts">
import { computed, ref } from 'vue';
import { createFaqCategory, deleteFaqCategory, sortInput, updateFaqCategory, type FaqCategory } from '@/api/cms';
import { ActionBar, AppButton, ConfirmDialog, NoticeMessage, SidePanel, TextInput, showToast } from '@/components';
import { useSubmit } from '@/composables/useSubmit';

// Side panel of FAQ-categorieën: a new category (null) or an existing one from the list. A category with questions
// cannot be deleted; the server says so.
const { category } = defineProps<{ category: FaqCategory | null }>();
const emit = defineEmits<{ saved: [id: string]; removed: []; close: [] }>();

const form = ref({ name: category?.name ?? '', sort: String(category?.sort_order ?? 0) });
const confirmDelete = ref(false);

const save = useSubmit(async () => {
  const values = { name: form.value.name.trim(), sort_order: sortInput(form.value.sort) };
  const result = category === null ? await createFaqCategory(values) : await updateFaqCategory(category.id, values);
  showToast(category === null ? 'Categorie aangemaakt.' : 'Categorie opgeslagen.');
  emit('saved', result.id);
});

const remove = useSubmit(async () => {
  confirmDelete.value = false;
  if (category === null) return;
  await deleteFaqCategory(category.id);
  showToast('Categorie verwijderd.');
  emit('removed');
});

const error = computed(() => save.error.value ?? remove.fieldError('category') ?? remove.error.value);
</script>

<template>
  <SidePanel
    :title="category?.name ?? 'Nieuwe categorie'"
    :subtitle="category ? `${String(category.question_count)} vragen` : undefined"
    @close="emit('close')"
  >
    <div class="faq-category-panel">
      <NoticeMessage v-if="error" tone="error">{{ error }}</NoticeMessage>
      <form id="faq-category-form" class="faq-category-panel" novalidate @submit.prevent="save.submit">
        <TextInput v-model="form.name" label="Naam" required :maxlength="120" :error="save.fieldError('name')" />
        <TextInput
          v-model="form.sort"
          label="Volgorde"
          help="Lager staat eerder op /faq/."
          :error="save.fieldError('sort_order')"
        />
      </form>
    </div>
    <template #actions>
      <ActionBar>
        <template v-if="category" #start>
          <AppButton variant="danger" icon="trash" :busy="remove.busy.value" @click="confirmDelete = true">
            Verwijderen
          </AppButton>
        </template>
        <AppButton type="submit" form="faq-category-form" :busy="save.busy.value">Opslaan</AppButton>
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
    {{ category?.name }} wordt verwijderd. Dat kan alleen als er geen vragen meer in staan.
  </ConfirmDialog>
</template>

<style scoped>
.faq-category-panel {
  display: grid;
  gap: 1rem;
}
</style>
