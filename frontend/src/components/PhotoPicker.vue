<script setup lang="ts">
import { onBeforeUnmount, ref, watch } from 'vue';
import AppButton from './AppButton.vue';
import ConfirmDialog from './ConfirmDialog.vue';
import EmptyState from './EmptyState.vue';
import ErrorState from './ErrorState.vue';
import FilterBar from './FilterBar.vue';
import LoadingState from './LoadingState.vue';
import PhotoGrid from './PhotoGrid.vue';
import type { PhotoLoader, PhotoTile } from './types';

// Dialog to pick one photo, or several with `multiple`, from the library. The screen passes `load`, which searches
// the library page by page (the component knows no API); a search waits for a short pause, "Toon meer" adds the next page. "Kiezen" emits the chosen ids in the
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
  load: PhotoLoader;
}>();
const emit = defineEmits<{ choose: [ids: string[]]; cancel: [] }>();

const search = ref('');
const tiles = ref<PhotoTile[] | null>(null);
const loadError = ref<unknown>(null);
const chosen = ref<string[]>([]);
let searchTimer: ReturnType<typeof setTimeout> | undefined;
const hasMore = ref(false);
const loadingMore = ref(false);
let page = 1;
let ticket = 0;

/** Loads the first page, or adds the next one; an answer that a newer search overtook is dropped. */
async function fetchTiles(next = false): Promise<void> {
  const current = ++ticket;
  const wanted = next ? page + 1 : 1;
  loadError.value = null;
  loadingMore.value = next;
  try {
    const found = await load(search.value.trim(), wanted);
    if (current !== ticket) return;
    page = wanted;
    hasMore.value = found.hasMore;
    // An upload in between moves photos to the next page: a photo that is already shown is not added again.
    const shown = next ? (tiles.value ?? []) : [];
    const known = new Set(shown.map((tile) => tile.id));
    tiles.value = [...shown, ...found.tiles.filter((tile) => !known.has(tile.id))];
  } catch (caught) {
    if (current === ticket) loadError.value = caught;
  } finally {
    if (current === ticket) loadingMore.value = false;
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
    <FilterBar v-model:search="search" search-label="Zoek op titel, beschrijving of land" />
    <ErrorState v-if="loadError" :error="loadError" @retry="fetchTiles()" />
    <LoadingState v-else-if="!tiles" />
    <EmptyState v-else-if="tiles.length === 0" title="Geen foto's gevonden" />
    <div v-else class="photo-picker__grid">
      <PhotoGrid label="Foto's" :items="tiles" :selected-ids="chosen" @select="toggle" />
      <div v-if="hasMore" class="photo-picker__more">
        <AppButton variant="secondary" :busy="loadingMore" @click="fetchTiles(true)">Toon meer</AppButton>
      </div>
    </div>
  </ConfirmDialog>
</template>

<style scoped>
.photo-picker__grid {
  max-height: 50vh;
  overflow-y: auto;
  margin-top: 0.75rem;
}
.photo-picker__more {
  display: flex;
  justify-content: center;
  padding: 0.75rem 0;
}
</style>
