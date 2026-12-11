<script setup lang="ts">
import { computed, ref } from 'vue';
import { KIND_LABELS, mergeCategory, type CategoryDetail, type CategorySummary } from '@/api/categories';
import { AppButton, ConfirmDialog, SelectInput, showToast } from '@/components';
import { useSubmit } from '@/composables/useSubmit';

// Merge a duplicate (for example "saudi-arabie-2") into another category of the same kind: its photos move to the
// target and this category disappears. Asks for confirmation first, because it cannot be undone.
const { category, categories } = defineProps<{ category: CategoryDetail; categories: readonly CategorySummary[] }>();
const emit = defineEmits<{ merged: [targetId: string] }>();

const targetId = ref('');
const confirming = ref(false);

const options = computed(() =>
  categories
    .filter((other) => other.kind === category.kind && other.id !== category.id)
    .map((other) => ({ value: other.id, label: other.name })),
);
const targetName = computed(() => options.value.find((option) => option.value === targetId.value)?.label ?? '');

const merge = useSubmit(async () => {
  confirming.value = false;
  const target = await mergeCategory(category.id, targetId.value);
  showToast(`Samengevoegd met ${target.name}.`);
  emit('merged', target.id);
});
</script>

<template>
  <section class="category-merge" aria-labelledby="category-merge-title">
    <h3 id="category-merge-title" class="category-merge__title">Samenvoegen</h3>
    <SelectInput
      v-model="targetId"
      :label="`Samenvoegen met (${KIND_LABELS[category.kind].toLowerCase()})`"
      :options="options"
      placeholder="Kies een categorie"
      help="Foto's gaan mee naar de gekozen categorie; deze categorie verdwijnt."
      :error="merge.fieldError('target_id') ?? merge.error.value ?? undefined"
    />
    <div>
      <AppButton variant="secondary" :disabled="targetId === ''" :busy="merge.busy.value" @click="confirming = true">
        Samenvoegen
      </AppButton>
    </div>
    <ConfirmDialog
      :open="confirming"
      title="Categorieën samenvoegen?"
      confirm-label="Samenvoegen"
      danger
      @confirm="merge.submit"
      @cancel="confirming = false"
    >
      {{ category.name }} gaat op in {{ targetName }}. Dit kan niet ongedaan worden gemaakt.
    </ConfirmDialog>
  </section>
</template>

<style scoped>
.category-merge {
  display: grid;
  gap: 0.6rem;
  padding-top: 1rem;
  border-top: 1px solid var(--av-line);
}
.category-merge__title {
  font-size: 1rem;
}
</style>
