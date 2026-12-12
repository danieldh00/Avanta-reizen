<script setup lang="ts">
import { computed, ref } from 'vue';
import {
  createRedirect,
  deleteRedirect,
  getRedirect,
  updateRedirect,
  type Redirect,
  type RedirectInput,
} from '@/api/redirects';
import {
  ActionBar,
  AppButton,
  ConfirmDialog,
  ErrorState,
  LoadingState,
  NoticeMessage,
  SelectInput,
  SidePanel,
  TextInput,
  showToast,
} from '@/components';
import { useSubmit } from '@/composables/useSubmit';

// Zijpaneel van Doorverwijzingen: een nieuwe (id = null, eventueel met een oud adres uit het 404-logboek) of een
// bestaande doorverwijzing. Bij opslaan van een wijziging gaan alleen de gewijzigde velden mee.
const { id, from = '' } = defineProps<{ id: string | null; from?: string }>();
const emit = defineEmits<{ saved: [id: string]; removed: []; close: [] }>();

const STATUS_OPTIONS = [
  { value: '301', label: '301: blijvend verplaatst' },
  { value: '302', label: '302: tijdelijk' },
];

const redirect = ref<Redirect | null>(null);
const loadError = ref<unknown>(null);
const form = ref({ from: from, to: '', status: '301', note: '' });
const confirmDelete = ref(false);

const title = computed(() => (id === null ? 'Nieuwe doorverwijzing' : 'Doorverwijzing'));

function show(loaded: Redirect): void {
  redirect.value = loaded;
  form.value = { from: loaded.from_path, to: loaded.to_url, status: String(loaded.status), note: loaded.note };
}

async function load(): Promise<void> {
  if (id === null) return;
  loadError.value = null;
  try {
    show(await getRedirect(id));
  } catch (caught) {
    loadError.value = caught;
  }
}
void load();

function input(): RedirectInput {
  return {
    from_path: form.value.from.trim(),
    to_url: form.value.to.trim(),
    status: Number(form.value.status),
    note: form.value.note.trim(),
  };
}

function changes(current: Redirect): Partial<RedirectInput> {
  const next = input();
  const changed: Partial<RedirectInput> = {};
  if (next.from_path !== current.from_path) changed.from_path = next.from_path;
  if (next.to_url !== current.to_url) changed.to_url = next.to_url;
  if (next.status !== current.status) changed.status = next.status;
  if (next.note !== current.note) changed.note = next.note;
  return changed;
}

const save = useSubmit(async () => {
  const current = redirect.value;
  if (current === null) {
    const created = await createRedirect(input());
    showToast('Doorverwijzing aangemaakt.');
    emit('saved', created.id);
    return;
  }
  const changed = changes(current);
  if (Object.keys(changed).length > 0) show(await updateRedirect(current.id, changed));
  showToast('Doorverwijzing opgeslagen.');
  emit('saved', current.id);
});

const remove = useSubmit(async () => {
  confirmDelete.value = false;
  if (id === null) return;
  await deleteRedirect(id);
  showToast('Doorverwijzing verwijderd.');
  emit('removed');
});

const error = computed(() => save.error.value ?? remove.error.value);
</script>

<template>
  <SidePanel :title="title" :subtitle="redirect ? redirect.from_path : undefined" @close="emit('close')">
    <ErrorState v-if="loadError" :error="loadError" @retry="load" />
    <LoadingState v-else-if="id !== null && !redirect" />
    <div v-else class="redirect-panel">
      <NoticeMessage v-if="error" tone="error">{{ error }}</NoticeMessage>
      <NoticeMessage v-if="redirect" tone="info">
        {{ redirect.hits }} keer gebruikt<template v-if="redirect.last_hit_at"
          >, voor het laatst op {{ new Date(redirect.last_hit_at).toLocaleDateString('nl-NL') }}</template
        >.
      </NoticeMessage>
      <form id="redirect-form" class="redirect-panel" novalidate @submit.prevent="save.submit">
        <TextInput
          v-model="form.from"
          label="Oud adres"
          help="Begint met /, bijvoorbeeld /oude-reis/. Staat er inhoud op dit adres, dan wint die inhoud."
          required
          :maxlength="500"
          :error="save.fieldError('from_path')"
        />
        <TextInput
          v-model="form.to"
          label="Nieuw adres"
          help="Een pad op de site (/reis/nieuw/) of een https-adres."
          required
          :maxlength="1000"
          :error="save.fieldError('to_url')"
        />
        <SelectInput
          v-model="form.status"
          label="Soort"
          :options="STATUS_OPTIONS"
          required
          :error="save.fieldError('status')"
        />
        <TextInput v-model="form.note" label="Notitie" :maxlength="200" :error="save.fieldError('note')" />
      </form>
    </div>
    <template #actions>
      <ActionBar>
        <template v-if="redirect" #start>
          <AppButton variant="danger" icon="trash" :busy="remove.busy.value" @click="confirmDelete = true">
            Verwijderen
          </AppButton>
        </template>
        <AppButton type="submit" form="redirect-form" :busy="save.busy.value">Opslaan</AppButton>
      </ActionBar>
    </template>
  </SidePanel>
  <ConfirmDialog
    :open="confirmDelete"
    title="Doorverwijzing verwijderen?"
    confirm-label="Verwijderen"
    danger
    @confirm="remove.submit"
    @cancel="confirmDelete = false"
  >
    Bezoekers van “{{ redirect?.from_path }}” krijgen daarna weer een pagina niet gevonden.
  </ConfirmDialog>
</template>

<style scoped>
.redirect-panel {
  display: grid;
  gap: 1rem;
}
</style>
