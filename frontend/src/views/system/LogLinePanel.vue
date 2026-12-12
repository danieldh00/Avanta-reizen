<script setup lang="ts">
import type { LogLine } from '@/api/monitoring';
import { formatDateTime, SidePanel, StatusBadge } from '@/components';
import { levelBadge } from './states';

// One line of the log book in full: level, message, the kind of error and where in the code it happened.
const { line } = defineProps<{ line: LogLine }>();
const emit = defineEmits<{ close: [] }>();
</script>

<template>
  <SidePanel title="Logregel" :subtitle="formatDateTime(line.logged_at)" @close="emit('close')">
    <dl class="log-line">
      <dt>Niveau</dt>
      <dd>
        <StatusBadge :tone="levelBadge(line.level).tone">{{ levelBadge(line.level).label }}</StatusBadge>
      </dd>
      <dt>Melding</dt>
      <dd>{{ line.message }}</dd>
      <dt>Soort fout</dt>
      <dd>
        <code v-if="line.exception">{{ line.exception }}</code>
        <template v-else>–</template>
      </dd>
      <dt>Plaats</dt>
      <dd>
        <code v-if="line.location">{{ line.location }}</code>
        <template v-else>–</template>
      </dd>
    </dl>
  </SidePanel>
</template>

<style scoped>
.log-line {
  display: grid;
  grid-template-columns: max-content 1fr;
  gap: 0.6rem 1.25rem;
  margin: 0;
}
.log-line dt {
  color: var(--av-muted);
  font-weight: 600;
}
.log-line dd {
  margin: 0;
  color: var(--av-ink);
  overflow-wrap: anywhere;
}
@media (max-width: 479px) {
  .log-line {
    grid-template-columns: 1fr;
    gap: 0.15rem;
  }
  .log-line dd {
    margin-bottom: 0.6rem;
  }
}
</style>
