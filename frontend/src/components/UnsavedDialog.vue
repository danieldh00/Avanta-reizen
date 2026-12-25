<script setup lang="ts">
import { answerUnsaved, unsavedQuestion } from '@/composables/useUnsavedChanges';
import ConfirmDialog from './ConfirmDialog.vue';

// Asks before a panel with unsaved changes closes (useUnsavedChanges). Included once, in AppShell.
</script>

<template>
  <ConfirmDialog
    :open="unsavedQuestion"
    title="Wijzigingen niet opgeslagen"
    confirm-label="Niet opslaan"
    danger
    @confirm="answerUnsaved(true)"
    @cancel="answerUnsaved(false)"
  >
    Je hebt iets gewijzigd dat nog niet is opgeslagen. Ga je verder, dan ben je dat kwijt.
  </ConfirmDialog>
</template>
