<script setup lang="ts">
import { computed } from 'vue';
import { ApiContractError, ApiError } from '@/api/errors';
import AppButton from './AppButton.vue';

// Shown when loading fails. API errors show their own message; a contract error (answer did not match the schema)
// gets a fixed text, because its details are meant for developers, not for the person using the screen.
const { error, noRetry } = defineProps<{ error: unknown; noRetry?: boolean }>();

defineEmits<{ retry: [] }>();

const message = computed(() => {
  if (error instanceof ApiContractError)
    return 'De gegevens kwamen in een onverwachte vorm binnen. Meld dit bij de beheerder.';
  if (error instanceof ApiError) return error.message;
  return 'Er ging iets mis bij het laden.';
});
</script>

<template>
  <div class="error-state" role="alert">
    <p class="error-state__title">Laden mislukt</p>
    <p class="error-state__message">{{ message }}</p>
    <AppButton v-if="!noRetry" variant="secondary" @click="$emit('retry')">Opnieuw proberen</AppButton>
  </div>
</template>

<style scoped>
.error-state {
  display: grid;
  justify-items: center;
  gap: 0.5rem;
  padding: 2rem 1rem;
  text-align: center;
}
.error-state p {
  margin: 0;
}
.error-state__title {
  font-weight: 700;
  color: var(--av-danger);
}
</style>
