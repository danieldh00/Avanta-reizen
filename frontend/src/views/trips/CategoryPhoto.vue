<script setup lang="ts">
import { computed } from 'vue';
import { setCategoryImage, type CategoryDetail } from '@/api/categories';
import { PhotoField } from '@/components';
import { loadLibraryTiles, photoTile } from '@/composables/photoLibrary';
import { useSubmit } from '@/composables/useSubmit';

// The photo of a category: the current one, picked from the library (ready photos only) or removed. The choice is
// saved at once.
const { category } = defineProps<{ category: CategoryDetail }>();
const emit = defineEmits<{ changed: [category: CategoryDetail] }>();

const photo = computed(() => (category.image ? photoTile(category.image) : null));
let next: string | null = null;

const save = useSubmit(async () => {
  emit('changed', await setCategoryImage(category.id, next));
});

async function change(id: string | null): Promise<void> {
  next = id;
  await save.submit();
}
</script>

<template>
  <div class="category-photo">
    <PhotoField
      label="Foto"
      :photo="photo"
      :load="loadLibraryTiles"
      :busy="save.busy.value"
      :error="save.error.value ? (save.fieldError('media_id') ?? save.error.value) : undefined"
      @change="change"
    />
  </div>
</template>

<style scoped>
.category-photo {
  padding-top: 1rem;
  border-top: 1px solid var(--av-line);
}
</style>
