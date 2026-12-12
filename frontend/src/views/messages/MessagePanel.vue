<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { deleteMessage, getMessage, handleMessage, reopenMessage, type ContactMessage } from '@/api/messages';
import {
  ActionBar,
  AppButton,
  ConfirmDialog,
  ErrorState,
  formatDate,
  formatDateTime,
  LoadingState,
  NoticeMessage,
  showToast,
  SidePanel,
  StatusBadge,
  TextArea,
} from '@/components';
import { useSubmit } from '@/composables/useSubmit';

// Side panel of Berichten: the message with its sender and trip, and handling it with a note, reopening it or
// deleting it for good (with a confirmation). After every change the list reloads.
const { id } = defineProps<{ id: string }>();
const emit = defineEmits<{ close: []; changed: []; deleted: [] }>();

const NOTE_MAX = 1000;
const message = ref<ContactMessage | null>(null);
const loadError = ref<unknown>(null);
const note = ref('');
const confirmDelete = ref(false);

async function load(): Promise<void> {
  loadError.value = null;
  try {
    message.value = await getMessage(id);
  } catch (caught) {
    loadError.value = caught;
  }
}
onMounted(load);

function updated(next: ContactMessage, toast: string): void {
  message.value = next;
  note.value = '';
  showToast(toast);
  emit('changed');
}

const handle = useSubmit(async () => {
  updated(await handleMessage(id, note.value), 'Bericht afgehandeld');
});
const reopen = useSubmit(async () => {
  updated(await reopenMessage(id), 'Bericht staat weer op nieuw');
});
const remove = useSubmit(async () => {
  confirmDelete.value = false;
  await deleteMessage(id);
  showToast('Bericht verwijderd');
  emit('deleted');
});
</script>

<template>
  <SidePanel
    :title="message?.subject || message?.name || 'Bericht'"
    :subtitle="message ? `${message.name} · ${formatDateTime(message.created_at)}` : undefined"
    back-label="Terug naar Berichten"
    @close="emit('close')"
  >
    <template v-if="message" #badge>
      <StatusBadge :tone="message.status === 'nieuw' ? 'info' : 'success'">{{ message.status_label }}</StatusBadge>
    </template>
    <ErrorState v-if="loadError" :error="loadError" @retry="load" />
    <LoadingState v-else-if="!message" />
    <div v-else class="message-panel">
      <NoticeMessage v-if="handle.error.value || reopen.error.value || remove.error.value" tone="error">
        {{ handle.error.value ?? reopen.error.value ?? remove.error.value }}
      </NoticeMessage>
      <dl class="message-facts">
        <dt>Naam</dt>
        <dd>{{ message.name }}</dd>
        <dt>E-mail</dt>
        <dd>
          <a :href="`mailto:${message.email}`">{{ message.email }}</a>
        </dd>
        <dt>Telefoon</dt>
        <dd>{{ message.phone || '-' }}</dd>
        <dt>Reis</dt>
        <dd>
          <template v-if="message.trip"
            >{{ message.trip.title }} · vertrek {{ formatDate(message.trip.departure_date) }}</template
          >
          <template v-else>-</template>
        </dd>
        <template v-if="message.handled_at">
          <dt>Afgehandeld</dt>
          <dd>
            {{ formatDateTime(message.handled_at)
            }}<template v-if="message.handled_by_name"> door {{ message.handled_by_name }}</template>
          </dd>
        </template>
        <template v-if="message.note">
          <dt>Notitie</dt>
          <dd class="message-text">{{ message.note }}</dd>
        </template>
      </dl>
      <section class="message-body" aria-labelledby="message-body-title">
        <h3 id="message-body-title" class="message-body__title">Bericht</h3>
        <p class="message-text">{{ message.message }}</p>
      </section>
      <form
        v-if="message.status === 'nieuw'"
        class="message-handle"
        aria-label="Afhandelen"
        @submit.prevent="handle.submit"
      >
        <TextArea
          v-model="note"
          label="Notitie (optioneel)"
          :rows="3"
          :maxlength="NOTE_MAX"
          :error="handle.fieldError('note')"
        />
        <ActionBar>
          <template #start>
            <AppButton variant="danger" icon="trash" @click="confirmDelete = true">Verwijderen</AppButton>
          </template>
          <AppButton type="submit" icon="check" :busy="handle.busy.value">Afhandelen</AppButton>
        </ActionBar>
      </form>
      <ActionBar v-else>
        <template #start>
          <AppButton variant="danger" icon="trash" @click="confirmDelete = true">Verwijderen</AppButton>
        </template>
        <AppButton variant="secondary" :busy="reopen.busy.value" @click="reopen.submit">Weer openen</AppButton>
      </ActionBar>
    </div>
    <ConfirmDialog
      :open="confirmDelete"
      title="Bericht verwijderen?"
      confirm-label="Verwijderen"
      danger
      @confirm="remove.submit"
      @cancel="confirmDelete = false"
    >
      Het bericht verdwijnt definitief, bijvoorbeeld bij spam.
    </ConfirmDialog>
  </SidePanel>
</template>

<style scoped>
.message-panel,
.message-handle {
  display: grid;
  gap: 1.25rem;
}
.message-facts {
  display: grid;
  grid-template-columns: minmax(8rem, auto) 1fr;
  gap: 0.4rem 1rem;
  margin: 0;
}
.message-facts dt {
  color: var(--av-muted);
}
.message-facts dd {
  margin: 0;
  overflow-wrap: anywhere;
}
.message-body__title {
  margin: 0 0 0.5rem;
  font-size: 1rem;
}
.message-text {
  margin: 0;
  white-space: pre-line;
  overflow-wrap: anywhere;
}
@media (max-width: 719px) {
  .message-facts {
    grid-template-columns: 1fr;
    gap: 0.1rem;
  }
  .message-facts dd {
    margin-bottom: 0.5rem;
  }
}
</style>
