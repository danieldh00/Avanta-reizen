<script setup lang="ts">
import { ref } from 'vue';
import AppButton from './AppButton.vue';
import PhotoPicker from './PhotoPicker.vue';
import type { PhotoTile } from './types';

// One photo from the library as a field (the photo of a category, the portrait of a guide): the current photo, a
// button to pick another and one to remove it. The screen saves the change (`change` with the id, or null).
const { photo, load } = defineProps<{
  label: string;
  photo: PhotoTile | null;
  load: (search: string) => Promise<PhotoTile[]>;
  busy?: boolean;
  error?: string | undefined;
}>();
const emit = defineEmits<{ change: [id: string | null] }>();

const picking = ref(false);

/** The picked photo; nothing picked or the same photo is no change. */
function choose(ids: string[]): void {
  picking.value = false;
  const [id] = ids;
  if (id !== undefined && id !== photo?.id) emit('change', id);
}
</script>

<template>
  <section class="photo-field" :aria-label="label">
    <h3 class="photo-field__title">{{ label }}</h3>
    <img v-if="photo?.thumbnailUrl" class="photo-field__image" :src="photo.thumbnailUrl" :alt="photo.alt" />
    <p v-else-if="photo" class="photo-field__none">{{ photo.title }}</p>
    <p v-else class="photo-field__none">Nog geen foto.</p>
    <p v-if="error" class="photo-field__error" role="alert">{{ error }}</p>
    <div class="photo-field__buttons">
      <AppButton variant="secondary" icon="image" :busy="busy" @click="picking = true">Foto kiezen</AppButton>
      <AppButton v-if="photo" variant="secondary" :busy="busy" @click="emit('change', null)">Geen foto</AppButton>
    </div>
    <PhotoPicker
      :open="picking"
      :title="`${label} kiezen`"
      :initial="photo ? [photo.id] : []"
      :load="load"
      @choose="choose"
      @cancel="picking = false"
    />
  </section>
</template>

<style scoped>
.photo-field {
  display: grid;
  gap: 0.6rem;
}
.photo-field__title {
  font-size: 1rem;
}
.photo-field__image {
  width: 100%;
  max-height: 220px;
  object-fit: cover;
  border-radius: var(--av-radius);
}
.photo-field__none {
  color: var(--av-muted);
}
.photo-field__error {
  color: var(--av-danger);
}
.photo-field__buttons {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
}
</style>
