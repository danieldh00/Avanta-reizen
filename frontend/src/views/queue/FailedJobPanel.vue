<script setup lang="ts">
import { ref } from 'vue';
import { forgetFailedJob, retryFailedJob, type FailedJob } from '@/api/queue';
import { ActionBar, AppButton, ConfirmDialog, formatDateTime, NoticeMessage, showToast, SidePanel } from '@/components';
import { useSubmit } from '@/composables/useSubmit';

// Side panel of Wachtrij: one failed job with its error; try it again or remove it for good.
const { job } = defineProps<{ job: FailedJob }>();
const emit = defineEmits<{ handled: []; close: [] }>();
const confirmForget = ref(false);

const retry = useSubmit(async () => {
  await retryFailedJob(job.id);
  showToast('Taak staat weer in de wachtrij');
  emit('handled');
});

const forget = useSubmit(async () => {
  confirmForget.value = false;
  await forgetFailedJob(job.id);
  showToast('Mislukte taak verwijderd');
  emit('handled');
});
</script>

<template>
  <SidePanel :title="job.job" :subtitle="`Mislukt op ${formatDateTime(job.failed_at)}`" @close="emit('close')">
    <div class="failed-job">
      <NoticeMessage v-if="retry.error.value || forget.error.value" tone="error">{{
        retry.error.value ?? forget.error.value
      }}</NoticeMessage>
      <h3 class="failed-job__label">Fout</h3>
      <p class="failed-job__error">{{ job.error || 'Geen foutmelding bewaard.' }}</p>
      <p class="failed-job__help">
        Opnieuw proberen zet de taak terug in de wachtrij; de achtergrond pakt hem binnen enkele seconden op. Mislukt
        hij weer, dan staat hij hier opnieuw.
      </p>
    </div>
    <template #actions>
      <ActionBar>
        <template #start>
          <AppButton variant="danger" :busy="forget.busy.value" @click="confirmForget = true">Verwijderen</AppButton>
        </template>
        <AppButton :busy="retry.busy.value" @click="retry.submit">Opnieuw proberen</AppButton>
      </ActionBar>
    </template>
    <ConfirmDialog
      :open="confirmForget"
      title="Mislukte taak verwijderen?"
      confirm-label="Verwijderen"
      danger
      @confirm="forget.submit"
      @cancel="confirmForget = false"
    >
      De taak wordt niet meer uitgevoerd. Een mail in deze taak gaat dan niet meer weg.
    </ConfirmDialog>
  </SidePanel>
</template>

<style scoped>
.failed-job {
  display: grid;
  gap: 0.5rem;
}
.failed-job__label {
  margin: 0;
  font-size: 14px;
  color: var(--av-ink);
}
.failed-job__error {
  margin: 0;
  padding: 0.75rem;
  border-radius: var(--av-radius);
  background: var(--av-ground);
  font-family: ui-monospace, monospace;
  font-size: 13px;
  overflow-wrap: anywhere;
}
.failed-job__help {
  margin: 0;
  color: var(--av-text);
}
</style>
