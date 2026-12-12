<script setup lang="ts">
import FormField from './FormField.vue';

// Multi-line plain text. Formatted text uses the RichTextEditor (later package), never this component.
const model = defineModel<string>({ default: '' });

const { rows = 4 } = defineProps<{
  label: string;
  help?: string | undefined;
  error?: string | undefined;
  required?: boolean;
  rows?: number;
  maxlength?: number | undefined;
}>();
</script>

<template>
  <FormField :label="label" :help="help" :error="error" :required="required">
    <template #default="field">
      <textarea
        :id="field.id"
        v-model="model"
        class="av-input text-area"
        :rows="rows"
        :required="required"
        :maxlength="maxlength"
        :aria-invalid="field.invalid || undefined"
        :aria-describedby="field.describedBy"
      ></textarea>
    </template>
  </FormField>
</template>

<style scoped>
.text-area {
  display: block;
  resize: vertical;
  line-height: 1.5;
}
</style>
