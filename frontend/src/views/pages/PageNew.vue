<script setup lang="ts">
import { computed, ref } from 'vue';
import { createPage, type PageSummary } from '@/api/pages';
import { CheckboxInput, NoticeMessage, SelectInput, TextInput, showToast } from '@/components';
import { useSubmit } from '@/composables/useSubmit';
import { differsFromStart, useUnsavedChanges } from '@/composables/useUnsavedChanges';
import { parentOptions } from './pageForm';

// The form of a new page: title, address and the page it sits under, or the homepage (when there is none yet). The
// page starts offline with its title as the concept; the panel then opens it.
const { pages } = defineProps<{ pages: readonly PageSummary[] }>();
const emit = defineEmits<{ created: [id: string] }>();

const form = ref({ title: '', slug: '', parentId: '', homepage: false });
const release = useUnsavedChanges(differsFromStart(() => form.value));
const hasHomepage = computed(() => pages.some((page) => page.path === '/'));
const parents = computed(() => parentOptions(pages, null));
const parentPath = computed(() => pages.find((page) => page.id === form.value.parentId)?.path ?? '/');

const create = useSubmit(async () => {
  const created = await createPage({
    title: form.value.title.trim(),
    slug: form.value.homepage ? '' : form.value.slug.trim(),
    parent_id: form.value.homepage || form.value.parentId === '' ? null : form.value.parentId,
    homepage: form.value.homepage,
  });
  showToast('Pagina aangemaakt.');
  release();
  emit('created', created.id);
});

defineExpose({ busy: create.busy });
</script>

<template>
  <form id="page-form" class="page-new" novalidate @submit.prevent="create.submit">
    <NoticeMessage v-if="create.error.value" tone="error">{{ create.error.value }}</NoticeMessage>
    <TextInput v-model="form.title" label="Titel" required :maxlength="200" :error="create.fieldError('title')" />
    <CheckboxInput
      v-if="!hasHomepage"
      v-model="form.homepage"
      label="Dit is de homepage"
      :error="create.fieldError('homepage')"
    />
    <template v-if="!form.homepage">
      <SelectInput
        v-model="form.parentId"
        label="Onder pagina"
        :options="parents"
        placeholder="Geen (bovenaan de site)"
        :error="create.fieldError('parent_id')"
      />
      <TextInput
        v-model="form.slug"
        label="Adres"
        required
        :help="`De pagina wordt ${parentPath}<adres>/. Alleen kleine letters, cijfers en streepjes.`"
        :maxlength="80"
        :error="create.fieldError('slug')"
      />
    </template>
  </form>
</template>

<style scoped>
.page-new {
  display: grid;
  gap: 1rem;
}
</style>
