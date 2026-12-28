<script setup lang="ts">
import { computed } from 'vue';
import { ConfirmDialog } from '@/components';
import type { DraftQuestion } from './draftQuestion';

// The question before an action on a page or blog post that wipes work: deleting it, throwing the concept away, or
// putting an older version in the place of an open concept. The default slot says what deleting means.
const { question, noun, hasPublication } = defineProps<{
  question: DraftQuestion | null;
  /** "Pagina" or "Bericht". */
  noun: string;
  /** Published here or imported; without it, throwing the concept away leaves nothing. */
  hasPublication: boolean;
}>();
const emit = defineEmits<{ confirm: [question: DraftQuestion]; cancel: [] }>();

const texts = computed(() => {
  if (question === 'discard') return { title: 'Concept weggooien?', confirm: 'Concept weggooien' };
  if (question === 'restore') return { title: 'Concept vervangen?', confirm: 'Versie terugzetten' };
  return { title: `${noun} verwijderen?`, confirm: 'Verwijderen' };
});

function confirm(): void {
  if (question !== null) emit('confirm', question);
}
</script>

<template>
  <ConfirmDialog
    :open="question !== null"
    :title="texts.title"
    :confirm-label="texts.confirm"
    danger
    @confirm="confirm"
    @cancel="emit('cancel')"
  >
    <template v-if="question === 'discard'">
      {{
        hasPublication
          ? 'Alle wijzigingen sinds de laatste publicatie gaan weg. Dit kan niet ongedaan worden gemaakt.'
          : 'Er is nog nooit iets gepubliceerd: alle tekst gaat weg. Dit kan niet ongedaan worden gemaakt.'
      }}
    </template>
    <template v-else-if="question === 'restore'">
      De gekozen versie komt in de plaats van het concept waar nu aan gewerkt wordt. Dat concept wordt niet bewaard.
    </template>
    <slot v-else />
  </ConfirmDialog>
</template>
