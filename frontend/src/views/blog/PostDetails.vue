<script setup lang="ts">
import { computed, ref } from 'vue';
import { setPostDetails, type PostDetail } from '@/api/posts';
import { AppButton, CheckboxInput, MultiSelect, NoticeMessage, showToast } from '@/components';
import { useSubmit } from '@/composables/useSubmit';

// Categories, tags and "uitgelicht" of a post. These go online at once (no concept): they only sort the post on the
// site. At most one post is featured; choosing this one ends the other. Only a post that is online can be featured.
const { post } = defineProps<{ post: PostDetail }>();
const emit = defineEmits<{ changed: [post: PostDetail] }>();

const categories = ref(post.term_ids.filter((id) => kindOf(id) === 'categorie'));
const tags = ref(post.term_ids.filter((id) => kindOf(id) === 'tag'));
const featured = ref(post.featured);

function kindOf(id: string): string | undefined {
  return post.term_choices.find((term) => term.id === id)?.kind;
}
const options = (kind: string) =>
  computed(() =>
    post.term_choices.filter((term) => term.kind === kind).map((term) => ({ value: term.id, label: term.name })),
  );
const categoryOptions = options('categorie');
const tagOptions = options('tag');

const save = useSubmit(async () => {
  const saved = await setPostDetails(post.id, {
    term_ids: [...categories.value, ...tags.value],
    featured: featured.value,
  });
  showToast('Kenmerken opgeslagen.');
  emit('changed', saved);
});
</script>

<template>
  <form class="post-details" novalidate @submit.prevent="save.submit">
    <NoticeMessage v-if="save.error.value" tone="error">{{ save.error.value }}</NoticeMessage>
    <MultiSelect
      v-model="categories"
      label="Categorieën"
      :options="categoryOptions"
      help="Beheer de lijst onder Blog > Categorieën en tags."
      :error="save.fieldError('term_ids')"
    />
    <MultiSelect v-model="tags" label="Tags" :options="tagOptions" />
    <CheckboxInput
      v-model="featured"
      label="Uitgelicht bovenaan de blog"
      help="Er is maar één uitgelicht bericht; dit vervangt het vorige."
      :error="save.fieldError('featured')"
    />
    <div>
      <AppButton type="submit" variant="secondary" :busy="save.busy.value">Kenmerken opslaan</AppButton>
    </div>
  </form>
</template>

<style scoped>
.post-details {
  display: grid;
  gap: 1rem;
}
</style>
