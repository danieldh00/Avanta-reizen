<script setup lang="ts">
import type { BadgeTone } from './types';

// A status as a coloured label. The colour is never the only signal: the text always says the status. Each domain maps
// its own statuses (aanmelding, betaling, publicatie) to one of these tones.
const { tone = 'neutral' } = defineProps<{ tone?: BadgeTone }>();
</script>

<template>
  <span class="status-badge" :class="`status-badge--${tone}`"><slot /></span>
</template>

<style scoped>
.status-badge {
  display: inline-block;
  padding: 0.05rem 0.55rem;
  border-radius: 999px;
  font-size: 13px;
  font-weight: 600;
  white-space: nowrap;
  background: #eeeef0;
  color: #4a4950;
}
.status-badge--info {
  background: #e4edf8;
  color: #1f4b7a;
}
.status-badge--warning {
  background: #fbf0d9;
  color: #734600;
}
.status-badge--success {
  background: #e2f1e5;
  color: var(--av-success);
}
.status-badge--danger {
  background: #f7e6e2;
  color: var(--av-accent-dark);
}
.status-badge--outline {
  background: var(--av-surface);
  color: var(--av-accent-dark);
  box-shadow: inset 0 0 0 1px var(--av-accent);
}
.status-badge--cancelled {
  text-decoration: line-through;
}
</style>
