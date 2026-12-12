<script setup lang="ts">
import { ref } from 'vue';
import { setListHeaderImage, updateListHeader, type ListHeader, type ListHeaderInput } from '@/api/cms';
import { ActionBar, AppButton, NoticeMessage, SidePanel, TextArea, TextInput, showToast } from '@/components';
import { useSubmit } from '@/composables/useSubmit';
import PhotoSection from './PhotoSection.vue';

// Side panel of Lijstpagina's: the texts of one header (saved with Opslaan) and its photo (saved at once).
const { header } = defineProps<{ header: ListHeader }>();
const emit = defineEmits<{ changed: [header: ListHeader]; close: [] }>();

const form = ref<ListHeaderInput>({
  pretitle: header.pretitle,
  title: header.title,
  introduction: header.introduction,
});

const save = useSubmit(async () => {
  const saved = await updateListHeader(header.key, {
    pretitle: form.value.pretitle.trim(),
    title: form.value.title.trim(),
    introduction: form.value.introduction.trim(),
  });
  showToast('Kop opgeslagen.');
  emit('changed', saved);
});

const saveImage = (mediaId: string | null) => setListHeaderImage(header.key, mediaId);
</script>

<template>
  <SidePanel :title="header.label" :subtitle="header.path || 'Formulier bij elke reis'" @close="emit('close')">
    <div class="list-header-panel">
      <NoticeMessage v-if="save.error.value" tone="error">{{ save.error.value }}</NoticeMessage>
      <form id="list-header-form" class="list-header-panel" novalidate @submit.prevent="save.submit">
        <TextInput
          v-model="form.pretitle"
          label="Bovenregel"
          help="De kleine regel boven de titel."
          :maxlength="120"
          :error="save.fieldError('pretitle')"
        />
        <TextInput v-model="form.title" label="Titel" required :maxlength="120" :error="save.fieldError('title')" />
        <TextArea
          v-model="form.introduction"
          label="Inleiding"
          :maxlength="400"
          :error="save.fieldError('introduction')"
        />
      </form>
      <PhotoSection :image="header.image" :save="saveImage" @changed="emit('changed', $event)" />
    </div>
    <template #actions>
      <ActionBar>
        <AppButton type="submit" form="list-header-form" :busy="save.busy.value">Opslaan</AppButton>
      </ActionBar>
    </template>
  </SidePanel>
</template>

<style scoped>
.list-header-panel {
  display: grid;
  gap: 1rem;
}
</style>
