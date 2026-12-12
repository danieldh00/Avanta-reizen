<script setup lang="ts">
import type { Infobrief } from '@/api/infobrief';
import { DataList, StatusBadge, type DataColumn } from '@/components';

// Who gets the infobrief (draft) or who got it (sent): names and states, never addresses. The names of the skipped
// people tell why they are skipped.
const { recipients } = defineProps<{ recipients: Infobrief['recipients'] }>();

type Recipient = Infobrief['recipients'][number];
const columns: DataColumn<Recipient>[] = [
  { key: 'name', label: 'Naam' },
  { key: 'status', label: 'Status' },
];
const tone = (recipient: Recipient) =>
  recipient.status === 'verzonden'
    ? 'success'
    : recipient.status === 'mislukt' || recipient.status === 'onzeker'
      ? 'warning'
      : 'neutral';
</script>

<template>
  <DataList
    :columns="columns"
    :rows="recipients"
    :row-key="(recipient) => `${recipient.name}-${recipient.role}`"
    caption="Ontvangers"
    readonly
    empty-text="Er is niemand om de infobrief naar te sturen"
  >
    <template #cell-status="{ row }">
      <StatusBadge :tone="tone(row)">{{ row.status_label }}</StatusBadge>
      <span v-if="row.note" class="infobrief-recipients__note">{{ row.note }}</span>
    </template>
    <template #card="{ row }">
      <strong>{{ row.name }}</strong>
      <span class="infobrief-recipients__note">{{ row.status_label }}{{ row.note ? ` · ${row.note}` : '' }}</span>
    </template>
  </DataList>
</template>

<style scoped>
.infobrief-recipients__note {
  display: block;
  font-size: 13px;
  color: var(--av-muted);
}
</style>
