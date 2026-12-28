<script setup lang="ts">
import { computed, defineAsyncComponent } from 'vue';
import AppButton from './AppButton.vue';
import PhotoField from './PhotoField.vue';
import PhotoListField from './PhotoListField.vue';
import SelectInput from './SelectInput.vue';
import TextArea from './TextArea.vue';
import TextInput from './TextInput.vue';
import type { BlockChoice, BlockFieldDef } from './blocks';
import type { PhotoTile, RichTextPhotos } from './types';

// One field of a block, drawn by its kind from the catalog: text, textarea, richtext, link, select, image, images,
// youtube, source and repeat (rows of sub fields, which use this component again). The value goes up as it is typed;
// the server cleans and checks it on save and names errors as `<errorKey>` or `<errorKey>.<row>.<sub field>`.
const RichTextEditor = defineAsyncComponent(() => import('./RichTextEditor.vue'));

const {
  field,
  value,
  errorKey,
  fieldError,
  sources = {},
  photo,
  load,
  textPhotos,
} = defineProps<{
  field: BlockFieldDef;
  value: unknown;
  errorKey: string;
  fieldError: (key: string) => string | undefined;
  sources?: Record<string, BlockChoice[]>;
  photo: (id: string) => PhotoTile;
  load: (search: string) => Promise<PhotoTile[]>;
  textPhotos?: RichTextPhotos | undefined;
}>();
const emit = defineEmits<{ update: [value: unknown] }>();

const HELP: Record<string, string> = {
  link: 'Een pad op deze site (/reis/), of een adres met https://, mailto: of tel:.',
  youtube: 'Het adres van de video op YouTube.',
};

const text = computed(() => (typeof value === 'string' ? value : ''));
const error = computed(() => fieldError(errorKey));
const maxlength = computed(() => field.max ?? undefined);
const choices = computed(() => field.choices ?? []);

/** A select shows its first choice when nothing was chosen yet (the server does the same). */
const selected = computed(() => (text.value === '' ? (choices.value[0]?.value ?? '') : text.value));

/** The choices of a source field; a value that is no longer in the list stays visible so it is not lost silently. */
const sourceOptions = computed(() => {
  const list = sources[field.source ?? ''] ?? [];
  return text.value === '' || list.some((choice) => choice.value === text.value)
    ? list
    : [...list, { value: text.value, label: `${text.value} (niet meer in de lijst)` }];
});

const imageIds = computed(() =>
  Array.isArray(value) ? value.filter((id): id is string => typeof id === 'string') : [],
);
const imageTiles = computed(() => imageIds.value.map((id) => photo(id)));

type Row = Record<string, unknown>;
const rows = computed<Row[]>(() =>
  Array.isArray(value) ? value.filter((row): row is Row => typeof row === 'object' && row !== null) : [],
);
const rowsFull = computed(() => rows.value.length >= (field.count ?? 0));

function setRow(index: number, name: string, next: unknown): void {
  emit(
    'update',
    rows.value.map((row, position) => (position === index ? { ...row, [name]: next } : row)),
  );
}

function removeRow(index: number): void {
  emit(
    'update',
    rows.value.filter((_, position) => position !== index),
  );
}

function moveRow(index: number, step: -1 | 1): void {
  const next = [...rows.value];
  const [moved] = next.splice(index, 1);
  if (moved === undefined) return;
  next.splice(index + step, 0, moved);
  emit('update', next);
}
</script>

<template>
  <TextArea
    v-if="field.kind === 'textarea'"
    :model-value="text"
    :label="field.label"
    :required="field.required"
    :maxlength="maxlength"
    :error="error"
    @update:model-value="emit('update', $event)"
  />
  <RichTextEditor
    v-else-if="field.kind === 'richtext'"
    :model-value="text"
    :label="field.label"
    :required="field.required"
    :error="error"
    :photos="textPhotos"
    @update:model-value="emit('update', $event)"
  />
  <SelectInput
    v-else-if="field.kind === 'select'"
    :model-value="selected"
    :label="field.label"
    :options="choices"
    :error="error"
    @update:model-value="emit('update', $event)"
  />
  <SelectInput
    v-else-if="field.kind === 'source'"
    :model-value="text"
    :label="field.label"
    :options="sourceOptions"
    :placeholder="field.empty ?? ''"
    :error="error"
    @update:model-value="emit('update', $event)"
  />
  <PhotoField
    v-else-if="field.kind === 'image'"
    :label="field.label"
    :photo="text === '' ? null : photo(text)"
    :load="load"
    :error="error"
    @change="emit('update', $event)"
  />
  <PhotoListField
    v-else-if="field.kind === 'images'"
    :label="field.label"
    :photos="imageTiles"
    :load="load"
    :error="error"
    @change="emit('update', $event)"
  />
  <section v-else-if="field.kind === 'repeat'" class="block-field__repeat" :aria-label="field.label">
    <h4 class="block-field__repeat-title">{{ field.label }}</h4>
    <p v-if="error" class="block-field__error" role="alert">{{ error }}</p>
    <fieldset v-for="(row, index) in rows" :key="index" class="block-field__row">
      <legend class="block-field__row-legend">{{ field.label }} {{ index + 1 }}</legend>
      <BlockFieldInput
        v-for="sub in field.fields ?? []"
        :key="sub.name"
        :field="sub"
        :value="row[sub.name]"
        :error-key="`${errorKey}.${String(index)}.${sub.name}`"
        :field-error="fieldError"
        :sources="sources"
        :photo="photo"
        :load="load"
        :text-photos="textPhotos"
        @update="setRow(index, sub.name, $event)"
      />
      <span class="block-field__row-actions">
        <AppButton variant="outline" icon="chevronUp" icon-only :disabled="index === 0" @click="moveRow(index, -1)">
          {{ field.label }} {{ index + 1 }} omhoog
        </AppButton>
        <AppButton
          variant="outline"
          icon="chevronDown"
          icon-only
          :disabled="index === rows.length - 1"
          @click="moveRow(index, 1)"
        >
          {{ field.label }} {{ index + 1 }} omlaag
        </AppButton>
        <AppButton variant="outline" icon="trash" icon-only @click="removeRow(index)">
          {{ field.label }} {{ index + 1 }} weghalen
        </AppButton>
      </span>
    </fieldset>
    <div>
      <AppButton variant="secondary" icon="plus" :disabled="rowsFull" @click="emit('update', [...rows, {}])">
        {{ field.label }} toevoegen
      </AppButton>
    </div>
  </section>
  <TextInput
    v-else
    :model-value="text"
    :label="field.label"
    :required="field.required"
    :maxlength="maxlength"
    :help="HELP[field.kind]"
    :error="error"
    @update:model-value="emit('update', $event)"
  />
</template>

<style scoped src="./block-editor.css"></style>
