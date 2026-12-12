<script setup lang="ts">
import { ref } from 'vue';
import { changePostSlug, type PostDetail } from '@/api/posts';
import { AppButton, NoticeMessage, TextInput, showToast } from '@/components';
import { useSubmit } from '@/composables/useSubmit';

// The address of a blog post (/<adres>/). The old address gets a permanent redirect (301), so links and search engines
// keep working.
const { post } = defineProps<{ post: PostDetail }>();
const emit = defineEmits<{ changed: [post: PostDetail] }>();

const slug = ref(post.slug);

const move = useSubmit(async () => {
  const moved = await changePostSlug(post.id, slug.value.trim());
  showToast('Adres gewijzigd. Het oude adres stuurt door naar het nieuwe.');
  emit('changed', moved);
});
</script>

<template>
  <form class="post-address" novalidate @submit.prevent="move.submit">
    <NoticeMessage v-if="move.error.value" tone="error">{{ move.error.value }}</NoticeMessage>
    <TextInput
      v-model="slug"
      label="Adres"
      required
      help="Het bericht staat op /<adres>/. Het oude adres stuurt door."
      :maxlength="80"
      :error="move.fieldError('slug')"
    />
    <div>
      <AppButton type="submit" variant="secondary" :busy="move.busy.value">Adres wijzigen</AppButton>
    </div>
  </form>
</template>

<style scoped>
.post-address {
  display: grid;
  gap: 1rem;
}
</style>
