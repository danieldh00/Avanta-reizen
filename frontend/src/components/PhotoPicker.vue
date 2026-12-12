<script setup lang="ts">
import { onBeforeUnmount, ref, watch } from 'vue';
import ConfirmDialog from './ConfirmDialog.vue';
import EmptyState from './EmptyState.vue';
import ErrorState from './ErrorState.vue';
import FilterBar from './FilterBar.vue';
import LoadingState from './LoadingState.vue';
import PhotoGrid from './PhotoGrid.vue';
import type { PhotoTile } from './types';

// Dialog to pick one photo, or several with `multiple`, from the library. The screen passes `load`, which searches
// the library (the component knows no API); a search waits for a short pause. "Kiezen" emits the chosen ids in the
// order they were clicked; nothing chosen emits an empty list.
const {
  open,
  multiple,
  initial = [],
  load,
} = defineProps<{
  open: boolean;
  title: string;
  multiple?: boolean;
  initial?: readonly string[];
  load: (search: string) => Promise<PhotoTile[]>;
}>();
const emit = defineEmits<{ choose: [ids: string[]]; cancel: [] }>();

const search = ref('');
const tiles = ref<PhotoTile[] | null>(null);
const loadError = ref<unknown>(null);
const chosen = ref<string[]>([]);
let searchTimer: ReturnType<typeof setTimeout> | undefined;
let ticket = 0;

async function fetchTiles(): Promise<void> {
  const current = ++ticket;
  loadError.value = null;
  try {
    const found = await load(search.value.trim());
    if (current === ticket) tiles.value = found;
  } catch (caught) {
    if (current === ticket) loadError.value = caught;
  }
}

watch(
  () => open,
  (isOpen) => {
    if (!isOpen) return;
    chosen.value = [...initial];
    void fetchTiles();
  },
  { immediate: true },
);
watch(search, () => {
  clearTimeout(searchTimer);
  searchTimer = setTimeout(() => void fetchTiles(), 300);
});
onBeforeUnmount(() => {
  clearTimeout(searchTimer);
  ticket += 1;
});

/** One click: in single mode it replaces the choice, in multiple mode it switches the photo on or off. */
function toggle(id: string): void {
  if (!multiple) chosen.value = [id];
  else if (chosen.value.includes(id)) chosen.value = chosen.value.filter((current) => current !== id);
  else chosen.value = [...chosen.value, id];
}
</script>

<template>
  <ConfirmDialog
    :open="open"
    :title="title"
    :confirm-label="multiple && chosen.length > 0 ? `Kiezen (${String(chosen.length)})` : 'Kiezen'"
    @confirm="emit('choose', [...chosen])"
    @cancel="emit('cancel')"
  >
    <FilterBar v-model:search="search" search-label="Zoek in de fotobibliotheek" />
    <ErrorState v-if="loadError" :error="loadError" @retry="fetchTiles" />
    <LoadingState v-else-if="!tiles" />
    <EmptyState v-else-if="tiles.length === 0" title="Geen foto's gevonden" />
    <div v-else class="photo-picker__grid">
      <PhotoGrid label="Foto's" :items="tiles" :selected-ids="chosen" @select="toggle" />
    </div>
  </ConfirmDialog>
</template>

<style scoped>
.photo-picker__grid {
  max-height: 50vh;
  overflow-y: auto;
  margin-top: 0.75rem;
}
</style>
