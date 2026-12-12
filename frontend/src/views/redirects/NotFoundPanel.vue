<script setup lang="ts">
import { computed } from 'vue';
import { ignoreNotFound, type NotFoundEntry } from '@/api/redirects';
import { ActionBar, AppButton, NoticeMessage, SidePanel, showToast } from '@/components';
import { useSubmit } from '@/composables/useSubmit';

// Zijpaneel van een adres uit het 404-logboek: maak er een doorverwijzing van, of negeer het (het komt terug als er
// opnieuw naar gevraagd wordt).
const { entry } = defineProps<{ entry: NotFoundEntry }>();
const emit = defineEmits<{ create: [path: string]; ignored: []; close: [] }>();

const ignore = useSubmit(async () => {
  await ignoreNotFound(entry.id);
  showToast('Adres genegeerd.');
  emit('ignored');
});

const date = (iso: string) => new Date(iso).toLocaleDateString('nl-NL');
const source = computed(() => (entry.referrer_host === '' ? 'onbekend' : entry.referrer_host));
</script>

<template>
  <SidePanel title="Niet gevonden" :subtitle="entry.path" @close="emit('close')">
    <div class="not-found-panel">
      <NoticeMessage v-if="ignore.error.value" tone="error">{{ ignore.error.value }}</NoticeMessage>
      <dl class="not-found-panel__facts">
        <dt>Keer gevraagd</dt>
        <dd>{{ entry.hits }}</dd>
        <dt>Eerste keer</dt>
        <dd>{{ date(entry.first_seen_at) }}</dd>
        <dt>Laatste keer</dt>
        <dd>{{ date(entry.last_seen_at) }}</dd>
        <dt>Laatst gevolgd vanaf</dt>
        <dd>{{ source }}</dd>
      </dl>
    </div>
    <template #actions>
      <ActionBar>
        <template #start>
          <AppButton variant="outline" :busy="ignore.busy.value" @click="ignore.submit">Negeren</AppButton>
        </template>
        <AppButton icon="forward" @click="emit('create', entry.path)">Doorverwijzing maken</AppButton>
      </ActionBar>
    </template>
  </SidePanel>
</template>

<style scoped>
.not-found-panel {
  display: grid;
  gap: 1rem;
}
.not-found-panel__facts {
  display: grid;
  grid-template-columns: max-content 1fr;
  gap: 0.35rem 1rem;
  margin: 0;
}
.not-found-panel__facts dt {
  color: var(--av-muted);
}
.not-found-panel__facts dd {
  margin: 0;
  overflow-wrap: anywhere;
}
</style>
