<script setup lang="ts">
import { ref } from 'vue';
import { createPost } from '@/api/posts';
import { NoticeMessage, TextInput, showToast } from '@/components';
import { useSubmit } from '@/composables/useSubmit';
import { differsFromStart, useUnsavedChanges } from '@/composables/useUnsavedChanges';

// The form of a new blog post: title and address. The post starts offline with its title as the concept; the panel
// then opens it.
const emit = defineEmits<{ created: [id: string] }>();

const form = ref({ title: '', slug: '' });
const release = useUnsavedChanges(differsFromStart(() => form.value));

const create = useSubmit(async () => {
  const created = await createPost({ title: form.value.title.trim(), slug: form.value.slug.trim() });
  showToast('Bericht aangemaakt.');
  release();
  emit('created', created.id);
});

defineExpose({ busy: create.busy });
</script>

<template>
  <form id="post-form" class="post-new" novalidate @submit.prevent="create.submit">
    <NoticeMessage v-if="create.error.value" tone="error">{{ create.error.value }}</NoticeMessage>
    <TextInput v-model="form.title" label="Titel" required :maxlength="200" :error="create.fieldError('title')" />
    <TextInput
      v-model="form.slug"
      label="Adres"
      required
      help="Het bericht komt op /<adres>/. Alleen kleine letters, cijfers en streepjes."
      :maxlength="80"
      :error="create.fieldError('slug')"
    />
  </form>
</template>

<style scoped>
.post-new {
  display: grid;
  gap: 1rem;
}
</style>
