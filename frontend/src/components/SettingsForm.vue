<script setup lang="ts">
import { ref, watch } from 'vue';
import { useUnsavedChanges } from '@/composables/useUnsavedChanges';
import type { SettingField, SettingValue } from '@/api/settings';
import ActionBar from './ActionBar.vue';
import AppButton from './AppButton.vue';
import CheckboxInput from './CheckboxInput.vue';
import SelectInput from './SelectInput.vue';
import TextArea from './TextArea.vue';
import TextInput from './TextInput.vue';

// Generic form for one settings section, built from the field definitions of the API. Only changed fields are sent,
// so two people editing different fields of one section do not overwrite each other. Secrets start empty: an empty
// secret keeps the stored one, "Wissen" removes it. Errors come in as `values.<key>` (the API's 422 keys).
const { fields, errors = {} } = defineProps<{
  fields: readonly SettingField[];
  errors?: Readonly<Record<string, readonly string[]>>;
  busy?: boolean;
}>();

const emit = defineEmits<{ save: [values: Record<string, SettingValue>, clear: string[]] }>();

/** Editable state per field: the text of a text-like field, the box of a yes/no field and "Wissen" of a secret. */
interface Entry {
  field: SettingField;
  text: string;
  flag: boolean;
  clear: boolean;
}

const entries = ref<Entry[]>([]);

watch(
  () => fields,
  (current) => {
    entries.value = current.map((field) => ({
      field,
      text: field.type === 'secret' || field.value === null ? '' : String(field.value),
      flag: field.value === true,
      clear: false,
    }));
  },
  { immediate: true },
);

const errorFor = (key: string): string | undefined => errors[`values.${key}`]?.[0];
const inputType = (field: SettingField) => (field.type === 'email' || field.type === 'url' ? field.type : 'text');
/** The maxlength attribute only when the API names a maximum (exactOptionalPropertyTypes forbids undefined). */
const limit = (field: SettingField) => (field.max === null || field.type === 'int' ? {} : { maxlength: field.max });
const helpFor = (field: SettingField): string | undefined => {
  if (field.type === 'secret') {
    const state = field.is_set ? 'Er is een waarde opgeslagen; laat leeg om die te houden.' : 'Nog niet ingesteld.';
    return [field.help, state].filter(Boolean).join(' ');
  }
  if (field.type === 'int')
    return [field.help, `Van ${String(field.min ?? 0)} tot ${String(field.max ?? '')}.`].filter(Boolean).join(' ');
  return field.help || undefined;
};

/** The changed fields and the secrets to remove. A new value for a secret wins from "Wissen". */
function changes(): { values: Record<string, SettingValue>; clear: string[] } {
  const values: Record<string, SettingValue> = {};
  for (const entry of entries.value) {
    const { key, type, value } = entry.field;
    if (type === 'bool') {
      if (entry.flag !== value) values[key] = entry.flag;
    } else if (type === 'int') {
      // A whole number goes as a number; anything else (empty, "1,5", "abc") goes as typed so the server answers
      // with a field error instead of storing 0 or null.
      const text = entry.text.trim();
      if (text !== String(value ?? '')) values[key] = /^-?\d+$/.test(text) ? Number(text) : text;
    } else if (type === 'secret' ? entry.text !== '' : entry.text !== String(value ?? '')) {
      values[key] = entry.text;
    }
  }
  const clear = entries.value
    .filter((entry) => entry.field.type === 'secret' && entry.clear && entry.text === '')
    .map((entry) => entry.field.key);
  return { values, clear };
}

useUnsavedChanges(() => {
  const { values, clear } = changes();
  return Object.keys(values).length + clear.length > 0;
});

function submit(): void {
  const { values, clear } = changes();
  emit('save', values, clear);
}
</script>

<template>
  <form class="settings-form" novalidate @submit.prevent="submit">
    <div class="settings-form__fields">
      <template v-for="entry in entries" :key="entry.field.key">
        <CheckboxInput
          v-if="entry.field.type === 'bool'"
          v-model="entry.flag"
          :label="entry.field.label"
          :help="helpFor(entry.field)"
          :error="errorFor(entry.field.key)"
        />
        <SelectInput
          v-else-if="entry.field.type === 'enum'"
          v-model="entry.text"
          :label="entry.field.label"
          :options="entry.field.choices"
          :help="helpFor(entry.field)"
          :error="errorFor(entry.field.key)"
          required
        />
        <TextArea
          v-else-if="entry.field.type === 'textarea'"
          v-model="entry.text"
          v-bind="limit(entry.field)"
          :label="entry.field.label"
          :help="helpFor(entry.field)"
          :error="errorFor(entry.field.key)"
          :required="entry.field.required"
        />
        <template v-else-if="entry.field.type === 'secret'">
          <TextInput
            v-model="entry.text"
            v-bind="limit(entry.field)"
            type="password"
            autocomplete="new-password"
            :label="entry.field.label"
            :help="helpFor(entry.field)"
            :error="errorFor(entry.field.key)"
          />
          <CheckboxInput
            v-if="entry.field.is_set && entry.text === ''"
            v-model="entry.clear"
            :label="`${entry.field.label} wissen`"
          />
        </template>
        <TextInput
          v-else
          v-model="entry.text"
          v-bind="limit(entry.field)"
          :type="inputType(entry.field)"
          :label="entry.field.label"
          :help="helpFor(entry.field)"
          :error="errorFor(entry.field.key)"
          :required="entry.field.required"
        />
      </template>
    </div>
    <ActionBar>
      <AppButton type="submit" :busy="busy">Opslaan</AppButton>
    </ActionBar>
  </form>
</template>

<style scoped>
.settings-form {
  border: 1px solid var(--av-line);
  border-radius: var(--av-radius-large);
  background: var(--av-surface);
}
.settings-form__fields {
  display: grid;
  gap: 1rem;
  padding: 1.25rem;
}
@media (max-width: 719px) {
  .settings-form__fields {
    padding: 1rem 0.75rem;
  }
}
</style>
