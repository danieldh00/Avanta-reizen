<script setup lang="ts">
import { AppButton, EmptyState, formatDateTime } from '@/components';

// The published versions of a page or post, newest first: who published it and when, with its note. "Terugzetten"
// makes that version the concept again; nothing changes on the site until it is published.
defineProps<{
  revisions: readonly {
    id: string;
    version: number;
    note: string;
    published_by: string | null;
    published_at: string;
  }[];
  busy?: boolean;
}>();
const emit = defineEmits<{ restore: [id: string] }>();
</script>

<template>
  <EmptyState v-if="revisions.length === 0" title="Nog niet gepubliceerd">
    Na elke publicatie staat hier een versie die u kunt terugzetten.
  </EmptyState>
  <ol v-else class="page-versions">
    <li v-for="revision in revisions" :key="revision.id" class="page-versions__item">
      <span class="page-versions__text">
        <strong>Versie {{ revision.version }}</strong>
        <span class="page-versions__meta">
          {{ formatDateTime(revision.published_at) }}{{ revision.published_by ? ` · ${revision.published_by}` : '' }}
        </span>
        <span v-if="revision.note" class="page-versions__meta">{{ revision.note }}</span>
      </span>
      <AppButton variant="outline" :disabled="busy" @click="emit('restore', revision.id)">
        Versie {{ revision.version }} terugzetten
      </AppButton>
    </li>
  </ol>
</template>

<style scoped>
.page-versions {
  display: grid;
  gap: 0.5rem;
  margin: 0;
  padding: 0;
  list-style: none;
}
.page-versions__item {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 0.5rem;
  padding: 0.6rem 0;
  border-bottom: 1px solid var(--av-line);
}
.page-versions__text {
  display: grid;
  gap: 0.15rem;
  min-width: 0;
}
.page-versions__meta {
  color: var(--av-muted);
  font-size: 14px;
  overflow-wrap: anywhere;
}
</style>
