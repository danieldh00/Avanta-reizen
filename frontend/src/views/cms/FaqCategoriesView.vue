<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { getFaqOverview, type FaqCategory } from '@/api/cms';
import { AppButton, DataList, PageHeader, SplitView, type DataColumn } from '@/components';
import FaqCategoryPanel from './FaqCategoryPanel.vue';

// FAQ-categorieën (right `content`): the categories in their order with the number of questions. The panel follows
// the URL: /app/faq/categorieen/<id> or /app/faq/categorieen/nieuw.
const route = useRoute();
const router = useRouter();
const BASE = '/app/faq/categorieen';

const categories = ref<FaqCategory[]>([]);
const loading = ref(true);
const loadError = ref<unknown>(null);

const columns: DataColumn<FaqCategory>[] = [
  { key: 'name', label: 'Naam', value: (row) => row.name },
  { key: 'question_count', label: 'Vragen', align: 'end', value: (row) => row.question_count },
  { key: 'sort_order', label: 'Volgorde', align: 'end', priority: 'low', value: (row) => row.sort_order },
];

const selectedId = computed(() => (typeof route.params.id === 'string' ? route.params.id : null));
const panelOpen = computed(() => selectedId.value !== null);
const selected = computed(() => categories.value.find((item) => item.id === selectedId.value) ?? null);

async function load(): Promise<void> {
  loading.value = true;
  loadError.value = null;
  try {
    categories.value = (await getFaqOverview()).categories;
  } catch (error) {
    loadError.value = error;
  } finally {
    loading.value = false;
  }
}

onMounted(load);

const open = (id: string) => router.push(`${BASE}/${id}`);
const close = () => router.push(BASE);

async function saved(id: string): Promise<void> {
  await load();
  if (id !== selectedId.value) await open(id);
}

async function removed(): Promise<void> {
  await close();
  await load();
}
</script>

<template>
  <SplitView :panel-open="panelOpen">
    <PageHeader title="FAQ-categorieën" :subtitle="`${String(categories.length)} categorieën`">
      <template #actions>
        <AppButton variant="outline" icon="back" @click="router.push('/app/faq')">Vragen</AppButton>
        <AppButton icon="plus" @click="open('nieuw')">Nieuwe categorie</AppButton>
      </template>
    </PageHeader>
    <DataList
      :columns="columns"
      :rows="categories"
      :row-key="(row) => row.id"
      caption="FAQ-categorieën"
      :selected-key="selectedId"
      :loading="loading"
      :error="loadError"
      :compact="panelOpen"
      empty-text="Nog geen categorieën"
      @select="open($event.id)"
      @retry="load"
    >
      <template #card="{ row }">
        <span class="faq-category-card">
          <strong>{{ row.name }}</strong>
          <span class="faq-category-sub">{{ row.question_count }} vragen</span>
        </span>
      </template>
    </DataList>
    <template #panel>
      <FaqCategoryPanel
        v-if="panelOpen && (selectedId === 'nieuw' || selected)"
        :key="selectedId ?? ''"
        :category="selectedId === 'nieuw' ? null : selected"
        @saved="saved"
        @removed="removed"
        @close="close"
      />
    </template>
  </SplitView>
</template>

<style scoped>
.faq-category-card {
  display: grid;
  gap: 0.15rem;
  color: var(--av-ink);
}
.faq-category-sub {
  font-size: 13px;
  color: var(--av-muted);
}
</style>
