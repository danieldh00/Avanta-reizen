<script setup lang="ts">
import { computed, ref } from 'vue';
import { BLOCK_FIELDS, revealBlock, updateBlock, type BlockState, type Person } from '@/api/persons';
import { ActionBar, AppButton, formatDate, SensitiveBlock, showToast } from '@/components';
import { useSubmit } from '@/composables/useSubmit';
import PersonBlockFields from './PersonBlockFields.vue';

// One shielded block of a person. Toon asks the server for the contents (audited); Verberg forgets them again.
// With the right to change, the opened block (or an empty one) can be edited; an art. 9 block only while its consent
// is active, which the server checks as well.
const { personId, block } = defineProps<{ personId: string; block: BlockState }>();
const emit = defineEmits<{ saved: [person: Person] }>();

const fields = BLOCK_FIELDS[block.slug];
const revealed = ref<Record<string, string> | null>(null);
const editing = ref(false);
const form = ref<Record<string, string>>({});

const mayFill = computed(() => block.can_edit && block.consent_active);
const note = computed(() => {
  if (!block.needs_consent) return undefined;
  return block.consent_active ? 'Toestemming gegeven (art. 9)' : 'Geen geldige toestemming: niet in te vullen';
});
const filledFields = computed(() => fields.filter((field) => (revealed.value?.[field.name] ?? '') !== ''));

const reveal = useSubmit(async () => {
  revealed.value = await revealBlock(personId, block.slug);
});

const save = useSubmit(async () => {
  const result = await updateBlock(personId, block.slug, form.value);
  revealed.value = { ...form.value };
  editing.value = false;
  showToast(`${block.label} opgeslagen`);
  emit('saved', result);
});

function startEditing(): void {
  form.value = Object.fromEntries(fields.map((field) => [field.name, revealed.value?.[field.name] ?? '']));
  editing.value = true;
}

function hide(): void {
  revealed.value = null;
  editing.value = false;
}

/** The value as shown: the label of a choice, a date in Dutch, otherwise the text itself. */
function shown(name: string, value: string): string {
  const field = fields.find((candidate) => candidate.name === name);
  if (field?.kind === 'date' && /^\d{4}-\d{2}-\d{2}$/.test(value)) return formatDate(value);
  return field?.options?.find((option) => option.value === value)?.label ?? value;
}
</script>

<template>
  <SensitiveBlock
    :title="block.label"
    :filled="block.filled"
    :can-view="block.can_view"
    :revealed="revealed !== null || editing"
    :busy="reveal.busy.value"
    :note="note"
    :error="reveal.error.value ?? undefined"
    @reveal="reveal.submit"
    @hide="hide"
  >
    <PersonBlockFields
      v-if="editing"
      v-model="form"
      :fields="fields"
      :errors="save.fieldErrors.value"
      :error="save.error.value"
    />
    <dl v-else-if="filledFields.length > 0" class="block-values">
      <template v-for="field in filledFields" :key="field.name">
        <dt>{{ field.label }}</dt>
        <dd>{{ shown(field.name, revealed?.[field.name] ?? '') }}</dd>
      </template>
    </dl>
    <p v-else class="block-empty">Niets ingevuld.</p>
    <template v-if="mayFill && (editing || revealed !== null || !block.filled)" #actions>
      <ActionBar v-if="editing">
        <AppButton variant="secondary" @click="editing = false">Annuleren</AppButton>
        <AppButton :busy="save.busy.value" @click="save.submit">Opslaan</AppButton>
      </ActionBar>
      <AppButton v-else variant="outline" @click="startEditing">{{ block.filled ? 'Wijzigen' : 'Invullen' }}</AppButton>
    </template>
  </SensitiveBlock>
</template>

<style scoped>
.block-values {
  display: grid;
  grid-template-columns: minmax(8rem, auto) 1fr;
  gap: 0.35rem 1rem;
  margin: 0;
  font-size: 14px;
}
.block-values dt {
  color: var(--av-muted);
}
.block-values dd {
  margin: 0;
  color: var(--av-ink);
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}
.block-empty {
  margin: 0;
  font-size: 14px;
  color: var(--av-muted);
}
@media (max-width: 720px) {
  .block-values {
    grid-template-columns: 1fr;
  }
  .block-values dd {
    margin-bottom: 0.4rem;
  }
}
</style>
