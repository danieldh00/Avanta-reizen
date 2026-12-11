<script setup lang="ts">
import TextInput from './TextInput.vue';

// E-mail address input: TextInput with the right type and autocomplete, so every form asks for an address the same way.
const model = defineModel<string>({ default: '' });

const { label = 'E-mailadres' } = defineProps<{
  label?: string;
  help?: string | undefined;
  error?: string | undefined;
  required?: boolean;
}>();
</script>

<template>
  <TextInput
    v-model="model"
    type="email"
    autocomplete="email"
    :label="label"
    :help="help"
    :error="error"
    :required="required"
  />
</template>
