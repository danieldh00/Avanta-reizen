<script setup lang="ts">
import { computed, ref } from 'vue';
import AppButton from './AppButton.vue';
import PhotoPicker from './PhotoPicker.vue';
import type { PhotoTile } from './types';

// An ordered list of library photos as a field (the gallery of a guide or a trip): each photo with buttons to move
// it earlier or later and to remove it, and a button to add photos from the library. Every change emits the new
// list of ids; the screen saves it.
const {
  photos,
  max = 40,
  load,
} = defineProps<{
  label: string;
  photos: readonly PhotoTile[];
  load: (search: string) => Promise<PhotoTile[]>;
  max?: number;
  busy?: boolean;
  error?: string | undefined;
}>();
const emit = defineEmits<{ change: [ids: string[]] }>();

const picking = ref(false);
const ids = computed(() => photos.map((photo) => photo.id));
const full = computed(() => photos.length >= max);

function move(index: number, step: -1 | 1): void {
  const next = [...ids.value];
  const target = index + step;
  const [moved] = next.splice(index, 1);
  if (moved === undefined || target < 0 || target > next.length) return;
  next.splice(target, 0, moved);
  emit('change', next);
}

function remove(index: number): void {
  emit(
    'change',
    ids.value.filter((_, position) => position !== index),
  );
}

/** Adds the picked photos that are not in the list yet, at the end, up to the maximum. */
function add(picked: string[]): void {
  picking.value = false;
  const fresh = picked.filter((id) => !ids.value.includes(id));
  if (fresh.length > 0) emit('change', [...ids.value, ...fresh].slice(0, max));
}
</script>

<template>
  <section class="photo-list-field" :aria-label="label">
    <h3 class="photo-list-field__title">{{ label }}</h3>
    <ol v-if="photos.length > 0" class="photo-list-field__list">
      <li v-for="(photo, index) in photos" :key="photo.id" class="photo-list-field__item">
        <img v-if="photo.thumbnailUrl" class="photo-list-field__thumb" :src="photo.thumbnailUrl" :alt="photo.alt" />
        <span v-else class="photo-list-field__thumb" aria-hidden="true"></span>
        <span class="photo-list-field__name">{{ photo.title }}</span>
        <span class="photo-list-field__actions">
          <AppButton variant="outline" icon="back" icon-only :disabled="busy || index === 0" @click="move(index, -1)">
            {{ photo.title }} eerder
          </AppButton>
          <AppButton
            variant="outline"
            icon="forward"
            icon-only
            :disabled="busy || index === photos.length - 1"
            @click="move(index, 1)"
          >
            {{ photo.title }} later
          </AppButton>
          <AppButton variant="outline" icon="close" icon-only :disabled="busy" @click="remove(index)">
            {{ photo.title }} weghalen
          </AppButton>
        </span>
      </li>
    </ol>
    <p v-else class="photo-list-field__none">Nog geen foto's.</p>
    <p v-if="error" class="photo-list-field__error" role="alert">{{ error }}</p>
    <div>
      <AppButton variant="secondary" icon="plus" :busy="busy" :disabled="full" @click="picking = true">
        Foto's toevoegen
      </AppButton>
    </div>
    <PhotoPicker
      :open="picking"
      :title="`Foto's toevoegen aan ${label.toLowerCase()}`"
      multiple
      :load="load"
      @choose="add"
      @cancel="picking = false"
    />
  </section>
</template>

<style scoped>
.photo-list-field {
  display: grid;
  gap: 0.6rem;
}
.photo-list-field__title {
  font-size: 1rem;
}
.photo-list-field__list {
  display: grid;
  gap: 0.4rem;
  margin: 0;
  padding: 0;
  list-style: none;
}
.photo-list-field__item {
  display: grid;
  grid-template-columns: 64px minmax(0, 1fr) auto;
  align-items: center;
  gap: 0.6rem;
  padding: 0.35rem;
  border: 1px solid var(--av-line);
  border-radius: var(--av-radius);
}
.photo-list-field__thumb {
  width: 64px;
  height: 48px;
  object-fit: cover;
  border-radius: var(--av-radius);
  background: var(--av-surface-alt);
}
.photo-list-field__name {
  overflow: hidden;
  font-size: 14px;
  white-space: nowrap;
  text-overflow: ellipsis;
}
.photo-list-field__actions {
  display: flex;
  gap: 0.25rem;
}
.photo-list-field__none {
  color: var(--av-muted);
}
.photo-list-field__error {
  color: var(--av-danger);
}
</style>
