<script setup lang="ts">
import type { BlockField } from '@/api/persons';
import { DateInput, EmailInput, NoticeMessage, RadioGroup, TextArea, TextInput } from '@/components';

// The inputs of one block, built from its field definitions (BLOCK_FIELDS). Field errors from the server come as
// `fields.<name>`.
const model = defineModel<Record<string, string>>({ required: true });
const { errors } = defineProps<{
  fields: readonly BlockField[];
  errors: Readonly<Record<string, readonly string[]>>;
  error: string | null;
}>();

const errorOf = (name: string): string | undefined => errors[`fields.${name}`]?.[0] ?? errors.fields?.[0];
const set = (name: string, value: string): void => {
  model.value = { ...model.value, [name]: value };
};
</script>

<template>
  <div class="block-fields">
    <NoticeMessage v-if="error && Object.keys(errors).length === 0" tone="error">{{ error }}</NoticeMessage>
    <template v-for="field in fields" :key="field.name">
      <DateInput
        v-if="field.kind === 'date'"
        :model-value="model[field.name] ?? ''"
        :label="field.label"
        :error="errorOf(field.name)"
        @update:model-value="set(field.name, $event)"
      />
      <RadioGroup
        v-else-if="field.kind === 'choice'"
        :model-value="model[field.name] ?? ''"
        :label="field.label"
        :options="field.options ?? []"
        :error="errorOf(field.name)"
        @update:model-value="set(field.name, $event)"
      />
      <TextArea
        v-else-if="field.kind === 'textarea'"
        :model-value="model[field.name] ?? ''"
        :label="field.label"
        :maxlength="field.max ?? 200"
        :error="errorOf(field.name)"
        @update:model-value="set(field.name, $event)"
      />
      <EmailInput
        v-else-if="field.kind === 'email'"
        :model-value="model[field.name] ?? ''"
        :label="field.label"
        :error="errorOf(field.name)"
        @update:model-value="set(field.name, $event)"
      />
      <TextInput
        v-else
        :model-value="model[field.name] ?? ''"
        :label="field.label"
        :maxlength="field.max ?? 200"
        :error="errorOf(field.name)"
        @update:model-value="set(field.name, $event)"
      />
    </template>
  </div>
</template>

<style scoped>
.block-fields {
  display: grid;
  gap: 1rem;
}
</style>
