<script setup lang="ts">
import type { PhotoTile } from './types';

// A grid of photo thumbnails (Fotobibliotheek, photo picker). Each tile is a button that selects the photo; the
// chosen one (or, with `selectedIds`, the chosen ones) is marked with aria-pressed. A photo without a thumbnail yet
// shows its status text instead.
const {
  items,
  selectedId = null,
  selectedIds = [],
} = defineProps<{
  items: readonly PhotoTile[];
  selectedId?: string | null;
  selectedIds?: readonly string[];
  label: string;
}>();

const isSelected = (id: string): boolean => id === selectedId || selectedIds.includes(id);

const emit = defineEmits<{ select: [id: string] }>();
</script>

<template>
  <ul class="photo-grid" :aria-label="label">
    <li v-for="item in items" :key="item.id">
      <button
        class="photo-grid__tile"
        :class="{ 'photo-grid__tile--selected': isSelected(item.id) }"
        type="button"
        :aria-pressed="isSelected(item.id)"
        @click="emit('select', item.id)"
      >
        <img
          v-if="item.thumbnailUrl"
          class="photo-grid__image"
          :src="item.thumbnailUrl"
          :alt="item.alt"
          loading="lazy"
        />
        <span v-else class="photo-grid__placeholder">{{ item.status ?? 'Geen voorbeeld' }}</span>
        <span class="photo-grid__title">{{ item.title }}</span>
      </button>
    </li>
  </ul>
</template>

<style scoped>
.photo-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(160px, 1fr));
  gap: 0.75rem;
  margin: 0;
  padding: 0;
  list-style: none;
}
.photo-grid__tile {
  display: grid;
  width: 100%;
  padding: 0;
  overflow: hidden;
  border: 1px solid var(--av-line);
  border-radius: var(--av-radius-large);
  background: var(--av-surface);
  color: var(--av-ink);
  font: inherit;
  text-align: left;
  cursor: pointer;
}
.photo-grid__tile:hover {
  border-color: var(--av-line-strong);
}
.photo-grid__tile--selected {
  border-color: var(--av-accent);
  box-shadow: 0 0 0 2px var(--av-accent);
}
.photo-grid__image,
.photo-grid__placeholder {
  width: 100%;
  aspect-ratio: 4 / 3;
  object-fit: cover;
  background: var(--av-surface-alt);
}
.photo-grid__placeholder {
  display: grid;
  place-items: center;
  font-size: 13px;
  color: var(--av-muted);
}
.photo-grid__title {
  overflow: hidden;
  padding: 0.5rem 0.65rem;
  font-size: 13px;
  white-space: nowrap;
  text-overflow: ellipsis;
}
@media (max-width: 719px) {
  .photo-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.5rem;
  }
}
</style>
