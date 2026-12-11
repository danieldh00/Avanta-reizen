<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { listUsers, type ManagedUser } from '@/api/users';
import {
  AppButton,
  DataList,
  FilterBar,
  formatDateTime,
  PageHeader,
  SplitView,
  StatusBadge,
  type DataColumn,
} from '@/components';
import UserPanel from './UserPanel.vue';

// Gebruikers (right `gebruikers`): list on the left, the selected user or the invite form in the side panel. The
// panel follows the URL: /app/gebruikers/<id> or /app/gebruikers/nieuw.
const route = useRoute();
const router = useRouter();
const users = ref<ManagedUser[]>([]);
const loading = ref(true);
const loadError = ref<unknown>(null);
const search = ref('');

const columns: DataColumn<ManagedUser>[] = [
  { key: 'name', label: 'Naam' },
  { key: 'role', label: 'Rol', value: (user) => user.role_label ?? 'Geen rol' },
  { key: 'status', label: 'Status' },
  { key: 'last_login_at', label: 'Laatst ingelogd', priority: 'low' },
];

const selectedId = computed(() => (typeof route.params.id === 'string' ? route.params.id : null));
const isNew = computed(() => selectedId.value === 'nieuw');
const selected = computed(() => users.value.find((user) => user.id === selectedId.value) ?? null);

const rows = computed(() => {
  const term = search.value.trim().toLowerCase();
  if (term === '') return users.value;
  return users.value.filter((user) => `${user.name} ${user.email}`.toLowerCase().includes(term));
});

async function load(): Promise<void> {
  loading.value = true;
  loadError.value = null;
  try {
    users.value = await listUsers();
  } catch (error) {
    loadError.value = error;
  } finally {
    loading.value = false;
  }
}

onMounted(load);

function open(id: string): void {
  void router.push({ name: 'users', params: { id } });
}

function close(): void {
  // A path, not the route name: navigating by name would keep the current :id.
  void router.push('/app/gebruikers');
}

/** Puts the saved user in the list (new or changed) and shows it in the panel. */
function saved(user: ManagedUser): void {
  const index = users.value.findIndex((existing) => existing.id === user.id);
  if (index === -1) users.value = [...users.value, user].sort((left, right) => left.name.localeCompare(right.name));
  else users.value = users.value.map((existing) => (existing.id === user.id ? user : existing));
  if (user.id !== selectedId.value) open(user.id);
}
</script>

<template>
  <SplitView :panel-open="isNew || selected !== null">
    <PageHeader title="Gebruikers" :subtitle="`${String(users.length)} gebruikers`">
      <template #actions>
        <AppButton icon="plus" @click="open('nieuw')">Gebruiker uitnodigen</AppButton>
      </template>
    </PageHeader>
    <FilterBar v-model:search="search" search-label="Zoek op naam of e-mailadres" :collapsed="selected !== null" />
    <DataList
      :columns="columns"
      :rows="rows"
      :row-key="(user) => user.id"
      caption="Gebruikers"
      :selected-key="selectedId"
      :loading="loading"
      :error="loadError"
      :compact="isNew || selected !== null"
      empty-text="Geen gebruikers gevonden"
      @select="open($event.id)"
      @retry="load"
    >
      <template #cell-name="{ row }">
        <strong class="users-name">{{ row.name }}</strong>
        <span class="users-sub">{{ row.email }}</span>
      </template>
      <template #cell-status="{ row }">
        <StatusBadge :tone="row.blocked ? 'danger' : 'success'">{{
          row.blocked ? 'Geblokkeerd' : 'Actief'
        }}</StatusBadge>
      </template>
      <template #cell-last_login_at="{ row }">{{
        row.last_login_at ? formatDateTime(row.last_login_at) : 'Nooit'
      }}</template>
      <template #card="{ row }">
        <span class="users-card">
          <strong class="users-name">{{ row.name }}</strong>
          <StatusBadge :tone="row.blocked ? 'danger' : 'success'">{{
            row.blocked ? 'Geblokkeerd' : 'Actief'
          }}</StatusBadge>
          <span class="users-sub">{{ row.email }} · {{ row.role_label ?? 'Geen rol' }}</span>
        </span>
      </template>
    </DataList>
    <template #panel>
      <UserPanel v-if="isNew" key="nieuw" :user="null" @saved="saved" @close="close" />
      <UserPanel v-else-if="selected" :key="selected.id" :user="selected" @saved="saved" @close="close" />
    </template>
  </SplitView>
</template>

<style scoped>
.users-name {
  display: block;
  color: var(--av-ink);
  font-weight: 600;
}
.users-sub {
  display: block;
  font-size: 13px;
  color: var(--av-muted);
  overflow-wrap: anywhere;
}
.users-card {
  display: grid;
  grid-template-columns: 1fr auto;
  align-items: start;
  gap: 0.15rem 0.75rem;
}
.users-card .users-sub {
  grid-column: 1 / -1;
}
</style>
