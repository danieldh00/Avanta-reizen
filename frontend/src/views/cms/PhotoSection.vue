<script setup lang="ts" generic="Saved">
import { computed } from 'vue';
import { PhotoField } from '@/components';
import { loadLibraryTiles, photoTile } from '@/composables/photoLibrary';
import { useSubmit } from '@/composables/useSubmit';

// The photo of a list header or blog term: the current one, picked from the library (ready photos only) or removed.
// The choice is saved at once through `save`; the saved record goes back through `changed`.
const { image, save } = defineProps<{
  image: { id: string; title: string; alt_text: string; thumbnail_url: string | null } | null;
  save: (mediaId: string | null) => Promise<Saved>;
}>();
const emit = defineEmits<{ changed: [saved: Saved] }>();

const photo = computed(() => (image ? photoTile(image) : null));
let next: string | null = null;

const submit = useSubmit(async () => {
  emit('changed', await save(next));
});

async function change(id: string | null): Promise<void> {
  next = id;
  await submit.submit();
}
</script>

<template>
  <div class="cms-photo">
    <PhotoField
      label="Foto"
      :photo="photo"
      :load="loadLibraryTiles"
      :busy="submit.busy.value"
      :error="submit.error.value ? (submit.fieldError('media_id') ?? submit.error.value) : undefined"
      @change="change"
    />
  </div>
</template>

<style scoped>
.cms-photo {
  padding-top: 1rem;
  border-top: 1px solid var(--av-line);
}
</style>
