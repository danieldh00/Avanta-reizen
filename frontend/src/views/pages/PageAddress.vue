<script setup lang="ts">
import { computed, ref } from 'vue';
import { movePage, type PageDetail, type PageSummary } from '@/api/pages';
import { AppButton, NoticeMessage, SelectInput, TextInput, showToast } from '@/components';
import { useSubmit } from '@/composables/useSubmit';
import { parentIdOf, parentOptions } from './pageForm';

// The address of a page: its own part and the page it sits under. A new address moves the subpages along, and every
// old address gets a permanent redirect (301), so links and search engines keep working. The homepage stays at /.
const { page, pages } = defineProps<{ page: PageDetail; pages: readonly PageSummary[] }>();
const emit = defineEmits<{ changed: [page: PageDetail] }>();

const slug = ref(page.slug);
const parentId = ref(parentIdOf(pages, page.parent_path));
const parents = computed(() => parentOptions(pages, page.path));
const parentPath = computed(() => pages.find((item) => item.id === parentId.value)?.path ?? '/');

const move = useSubmit(async () => {
  const moved = await movePage(page.id, slug.value.trim(), parentId.value === '' ? null : parentId.value);
  showToast('Adres gewijzigd. De oude adressen sturen door naar het nieuwe.');
  emit('changed', moved);
});
</script>

<template>
  <NoticeMessage v-if="page.homepage" tone="info">De homepage staat altijd op /.</NoticeMessage>
  <form v-else class="page-address" novalidate @submit.prevent="move.submit">
    <NoticeMessage v-if="move.error.value" tone="error">{{ move.error.value }}</NoticeMessage>
    <p class="page-address__now">Nu: {{ page.path }}</p>
    <SelectInput
      v-model="parentId"
      label="Onder pagina"
      :options="parents"
      placeholder="Geen (bovenaan de site)"
      :error="move.fieldError('parent_id')"
    />
    <TextInput
      v-model="slug"
      label="Adres"
      required
      :help="`Wordt ${parentPath}<adres>/. Subpagina's verhuizen mee; de oude adressen sturen door.`"
      :maxlength="80"
      :error="move.fieldError('slug')"
    />
    <div>
      <AppButton type="submit" variant="secondary" :busy="move.busy.value">Adres wijzigen</AppButton>
    </div>
  </form>
</template>

<style scoped>
.page-address {
  display: grid;
  gap: 1rem;
}
.page-address__now {
  color: var(--av-muted);
  overflow-wrap: anywhere;
}
</style>
