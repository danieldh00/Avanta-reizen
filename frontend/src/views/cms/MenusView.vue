<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { getMenus, type MenuItem, type MenuName, type Menus } from '@/api/cms';
import {
  AppButton,
  DataList,
  FilterChips,
  PageHeader,
  SplitView,
  type DataColumn,
  type FilterChip,
} from '@/components';
import MenuPanel from './MenuPanel.vue';

// Menu's (right `content`): the main menu (with submenu) or the footer menu as one list, children under their
// parent. The panel follows the URL: /app/menus/<id> or /app/menus/nieuw.
const route = useRoute();
const router = useRouter();
const BASE = '/app/menus';

const menus = ref<Menus | null>(null);
const loading = ref(true);
const loadError = ref<unknown>(null);
const menu = ref<MenuName>('hoofd');

const columns: DataColumn<MenuItem>[] = [
  { key: 'label', label: 'Tekst' },
  { key: 'href', label: 'Adres' },
  { key: 'sort_order', label: 'Volgorde', align: 'end', priority: 'low', value: (row) => row.sort_order },
];

const selectedId = computed(() => (typeof route.params.id === 'string' ? route.params.id : null));
const panelOpen = computed(() => selectedId.value !== null);

/** Every item of the shown menu, each top item followed by its children. */
const rows = computed<MenuItem[]>(() =>
  (menus.value?.menus.find((item) => item.key === menu.value)?.items ?? []).flatMap((item) => [item, ...item.children]),
);
const allItems = computed<MenuItem[]>(() =>
  (menus.value?.menus ?? []).flatMap((part) => part.items.flatMap((item) => [item, ...item.children])),
);
const mainTopItems = computed(() => menus.value?.menus.find((item) => item.key === 'hoofd')?.items ?? []);
const selected = computed(() => allItems.value.find((item) => item.id === selectedId.value) ?? null);

const chips = computed<FilterChip[]>(() =>
  (menus.value?.menus ?? []).map((part) => ({
    value: part.key,
    label: part.label,
    count: part.items.reduce((total, item) => total + 1 + item.children.length, 0),
  })),
);

async function load(): Promise<void> {
  loading.value = true;
  loadError.value = null;
  try {
    menus.value = await getMenus();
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
  const item = allItems.value.find((candidate) => candidate.id === id);
  if (item) menu.value = item.menu;
  if (id !== selectedId.value) await open(id);
}

async function removed(): Promise<void> {
  await close();
  await load();
}
</script>

<template>
  <SplitView :panel-open="panelOpen">
    <PageHeader title="Menu's" :subtitle="menus ? `Hoogstens ${String(menus.max_items)} items per menu` : undefined">
      <template #actions>
        <AppButton icon="plus" @click="open('nieuw')">Nieuw item</AppButton>
      </template>
    </PageHeader>
    <div class="menu-filters">
      <FilterChips v-model="menu" :chips="chips" label="Menu" />
    </div>
    <DataList
      :columns="columns"
      :rows="rows"
      :row-key="(row) => row.id"
      :caption="menu === 'hoofd' ? 'Hoofdmenu' : 'Menu in de voettekst'"
      :selected-key="selectedId"
      :loading="loading"
      :error="loadError"
      :compact="panelOpen"
      empty-text="Dit menu is leeg"
      @select="open($event.id)"
      @retry="load"
    >
      <template #cell-label="{ row }">
        <span :class="['menu-label', { 'menu-label--child': row.parent_id }]">{{ row.label }}</span>
      </template>
      <template #cell-href="{ row }">
        <span class="menu-href">{{ row.href }}</span>
      </template>
      <template #card="{ row }">
        <span :class="['menu-card', { 'menu-label--child': row.parent_id }]">
          <strong class="menu-label">{{ row.label }}</strong>
          <span class="menu-href">{{ row.href }}</span>
        </span>
      </template>
    </DataList>
    <template #panel>
      <MenuPanel
        v-if="panelOpen && (selectedId === 'nieuw' || selected)"
        :key="selectedId ?? ''"
        :item="selectedId === 'nieuw' ? null : selected"
        :default-menu="menu"
        :parents="mainTopItems"
        @saved="saved"
        @removed="removed"
        @close="close"
      />
    </template>
  </SplitView>
</template>

<style scoped>
.menu-filters {
  margin-bottom: 1rem;
}
.menu-label {
  color: var(--av-ink);
  font-weight: 600;
}
.menu-label--child {
  padding-left: 1.25rem;
  font-weight: 400;
}
.menu-href {
  font-size: 13px;
  color: var(--av-muted);
  overflow-wrap: anywhere;
}
.menu-card {
  display: grid;
  gap: 0.15rem;
}
</style>
