<script setup lang="ts">
import { computed, onUnmounted, ref } from 'vue';
import {
  deleteInfobrief,
  getInfobrief,
  infobriefOverviewUrl,
  retryInfobrief,
  saveInfobrief,
  sendInfobrief,
  sendInfobriefTest,
  type Infobrief,
  type InfobriefInput,
} from '@/api/infobrief';
import {
  ActionBar,
  AppButton,
  CheckboxInput,
  ConfirmDialog,
  ErrorState,
  ExportButton,
  formatDate,
  LoadingState,
  NoticeMessage,
  RichTextEditor,
  SidePanel,
  StatusBadge,
  showToast,
  TextInput,
} from '@/components';
import { useSubmit } from '@/composables/useSubmit';
import { useUnsavedChanges } from '@/composables/useUnsavedChanges';
import InfobriefNew from './InfobriefNew.vue';
import InfobriefRecipients from './InfobriefRecipients.vue';

// Side panel of Infobrief: a new draft (departure and subject), or an infobrief. A draft shows the text, who gets it
// and the actions test mail and send (with confirmation). A sent one is fixed: the overview of who got it, with
// retry for what failed. While it is being sent the panel refreshes itself every few seconds.
const { id } = defineProps<{ id: string | null }>();
const emit = defineEmits<{ saved: [id: string]; removed: []; close: [] }>();

const REFRESH_MS = 5000;

const infobrief = ref<Infobrief | null>(null);
const form = ref<InfobriefInput | null>(null);
const loadError = ref<unknown>(null);
const confirmSend = ref(false);
const confirmDelete = ref(false);
const newForm = ref<InstanceType<typeof InfobriefNew> | null>(null);
let timer: ReturnType<typeof setTimeout> | undefined;
let closed = false;

const isDraft = computed(() => infobrief.value?.status === 'concept');
const title = computed(() => (id === null ? 'Nieuwe infobrief' : (infobrief.value?.title ?? '') || 'Infobrief'));
const subtitle = computed(() => {
  const current = infobrief.value;
  if (current === null) return undefined;
  return `${current.trip_title}${current.departure_date ? ` · ${formatDate(current.departure_date)}` : ''}`;
});
const changed = computed(() => {
  const current = infobrief.value;
  const edited = form.value;
  return (
    current !== null &&
    edited !== null &&
    (edited.subject !== current.subject ||
      edited.body_html !== current.body_html ||
      edited.include_new !== current.include_new ||
      edited.include_guardians !== current.include_guardians)
  );
});
const release = useUnsavedChanges(() => isDraft.value && changed.value);
const counts = computed(() => infobrief.value?.recipient_counts ?? null);
const canSend = computed(() => isDraft.value && !changed.value && (counts.value?.total ?? 0) > 0);
const retryable = computed(() => {
  const current = infobrief.value?.counts;
  return current !== undefined && current.failed + current.waiting > 0 && infobrief.value?.status !== 'concept';
});

function show(loaded: Infobrief): void {
  infobrief.value = loaded;
  form.value = {
    subject: loaded.subject,
    body_html: loaded.body_html,
    include_new: loaded.include_new,
    include_guardians: loaded.include_guardians,
  };
  planRefresh(loaded);
}

/** While the infobrief is being sent: another refresh in a few seconds, unless the panel is closed by then. */
function planRefresh(loaded: Infobrief): void {
  clearTimeout(timer);
  if (!closed && loaded.status === 'verzenden') timer = setTimeout(() => void refresh(), REFRESH_MS);
}

async function load(): Promise<void> {
  if (id === null) return;
  loadError.value = null;
  try {
    show(await getInfobrief(id));
  } catch (caught) {
    loadError.value = caught;
  }
}
void load();
onUnmounted(() => {
  closed = true;
  clearTimeout(timer);
});

/** Quiet refresh while sending; a failure is ignored (the next round tries again). */
async function refresh(): Promise<void> {
  if (id === null) return;
  try {
    const loaded = await getInfobrief(id);
    if (closed) return;
    infobrief.value = loaded;
    planRefresh(loaded);
    if (loaded.status !== 'verzenden') emit('saved', loaded.id);
  } catch {
    if (!closed) timer = setTimeout(() => void refresh(), REFRESH_MS);
  }
}

const save = useSubmit(async () => {
  if (id === null || form.value === null) return false;
  show(await saveInfobrief(id, form.value));
  showToast('Concept opgeslagen.');
  emit('saved', id);
  return true;
});

const test = useSubmit(async () => {
  if (id === null) return;
  showToast(await sendInfobriefTest(id));
});

const send = useSubmit(async () => {
  confirmSend.value = false;
  if (id === null) return;
  showToast(await sendInfobrief(id));
  await load();
  emit('saved', id);
});

const retry = useSubmit(async () => {
  if (id === null) return;
  showToast(await retryInfobrief(id));
  await load();
  emit('saved', id);
});

const remove = useSubmit(async () => {
  confirmDelete.value = false;
  if (id === null) return;
  await deleteInfobrief(id);
  showToast('Concept verwijderd.');
  release();
  emit('removed');
});

/** Test mail goes out with the saved text, so a changed form is saved first. */
async function sendTest(): Promise<void> {
  if (changed.value && (await save.submit()) !== true) return;
  await test.submit();
}

const steps = [save, test, send, retry, remove];
const error = computed(() => steps.map((step) => step.error.value).find((message) => message !== null) ?? null);
const busy = computed(() => steps.some((step) => step.busy.value));
const tone = computed(() =>
  infobrief.value?.status === 'verzonden' ? 'success' : infobrief.value?.status === 'verzenden' ? 'info' : 'neutral',
);
</script>

<template>
  <SidePanel :title="title" :subtitle="subtitle" @close="emit('close')">
    <template v-if="infobrief" #badge>
      <StatusBadge :tone="tone">{{ infobrief.status_label }}</StatusBadge>
    </template>
    <ErrorState v-if="loadError" :error="loadError" @retry="load" />
    <InfobriefNew v-else-if="id === null" ref="newForm" @created="emit('saved', $event)" />
    <LoadingState v-else-if="!infobrief || !form" />
    <div v-else class="infobrief-panel">
      <NoticeMessage v-if="error" tone="error">{{ error }}</NoticeMessage>
      <form v-if="isDraft" id="infobrief-form" class="infobrief-panel__form" novalidate @submit.prevent="save.submit">
        <TextInput v-model="form.subject" label="Onderwerp" :maxlength="200" :error="save.fieldError('subject')" />
        <RichTextEditor v-model="form.body_html" label="Tekst" :error="save.fieldError('body_html')" />
        <CheckboxInput
          v-model="form.include_guardians"
          label="Ook naar de ouder of voogd van minderjarige deelnemers"
        />
        <CheckboxInput
          v-model="form.include_new"
          label="Ook naar nieuwe aanmeldingen"
          help="Nog niet bevestigd door het kantoor; het e-mailadres is niet gecontroleerd."
        />
      </form>
      <template v-else>
        <h3 class="infobrief-panel__subject">{{ infobrief.subject }}</h3>
        <NoticeMessage v-if="infobrief.status === 'verzenden'" tone="info">
          De infobrief wordt verstuurd, in het tempo van de mailserver. Dit scherm ververst zichzelf.
        </NoticeMessage>
        <p class="infobrief-panel__counts">
          Verstuurd: {{ infobrief.counts.sent }} · Wacht: {{ infobrief.counts.waiting }} · Mislukt:
          {{ infobrief.counts.failed }} · Niet zeker: {{ infobrief.counts.uncertain }} · Overgeslagen:
          {{ infobrief.counts.skipped }}
        </p>
        <NoticeMessage v-if="infobrief.counts.uncertain > 0" tone="warning">
          Bij een aantal mails stopte de verwerking terwijl ze werden verstuurd. Ze worden niet vanzelf opnieuw
          verstuurd; controleer of ze zijn aangekomen.
        </NoticeMessage>
      </template>
      <section class="infobrief-panel__recipients">
        <h3>{{ isDraft ? 'Ontvangers' : 'Verzendoverzicht' }}</h3>
        <NoticeMessage v-if="infobrief.too_many" tone="error">
          Deze reis heeft te veel aanmeldingen voor één mailing.
        </NoticeMessage>
        <p v-else-if="counts" class="infobrief-panel__counts">
          {{ counts.total }} mails: {{ counts.participants }} naar deelnemers, {{ counts.guardians }} naar ouders of
          voogden. {{ counts.skipped }} overgeslagen.
        </p>
        <InfobriefRecipients :recipients="infobrief.recipients" />
        <ExportButton v-if="!isDraft" :href="infobriefOverviewUrl(infobrief.id)" label="Verzendoverzicht (.xlsx)" />
      </section>
    </div>
    <template #actions>
      <ActionBar>
        <template v-if="infobrief && isDraft" #start>
          <AppButton variant="danger" icon="trash" :busy="remove.busy.value" @click="confirmDelete = true">
            Verwijderen
          </AppButton>
        </template>
        <AppButton v-if="id === null" type="submit" form="infobrief-new" :busy="newForm?.busy ?? false">
          Aanmaken
        </AppButton>
        <template v-else-if="infobrief && isDraft">
          <AppButton
            variant="secondary"
            type="submit"
            form="infobrief-form"
            :busy="save.busy.value"
            :disabled="!changed"
          >
            Concept opslaan
          </AppButton>
          <AppButton variant="outline" :busy="test.busy.value" :disabled="busy" @click="sendTest">
            Testmail naar mezelf
          </AppButton>
          <AppButton icon="mail" :disabled="busy || !canSend" @click="confirmSend = true">Versturen</AppButton>
        </template>
        <AppButton v-else-if="infobrief && retryable" :busy="retry.busy.value" :disabled="busy" @click="retry.submit">
          Opnieuw proberen
        </AppButton>
      </ActionBar>
    </template>
  </SidePanel>
  <ConfirmDialog
    :open="confirmSend"
    title="Infobrief versturen?"
    confirm-label="Versturen"
    @confirm="send.submit"
    @cancel="confirmSend = false"
  >
    De infobrief gaat naar {{ counts?.total ?? 0 }} adressen. Daarna kan de tekst niet meer worden gewijzigd en een
    verstuurde mail kan niet worden teruggehaald.
  </ConfirmDialog>
  <ConfirmDialog
    :open="confirmDelete"
    title="Concept verwijderen?"
    confirm-label="Verwijderen"
    danger
    @confirm="remove.submit"
    @cancel="confirmDelete = false"
  >
    Het concept wordt definitief verwijderd.
  </ConfirmDialog>
</template>

<style scoped>
.infobrief-panel,
.infobrief-panel__form,
.infobrief-panel__recipients {
  display: grid;
  gap: 1rem;
}
.infobrief-panel__subject {
  font-size: 1.1rem;
}
.infobrief-panel__counts {
  color: var(--av-muted);
  font-size: 14px;
}
</style>
