<script setup lang="ts">
import type { AuditEntry } from '@/api/audit';
import { formatDateTime, SidePanel } from '@/components';

// One audit entry in full: the whole record id, the shortened IP range, the details and the technical action code.
const { entry, actor } = defineProps<{ entry: AuditEntry; actor: string }>();
const emit = defineEmits<{ close: [] }>();
</script>

<template>
  <SidePanel :title="entry.action_label" :subtitle="formatDateTime(entry.occurred_at)" @close="emit('close')">
    <dl class="audit-entry">
      <dt>Gebruiker</dt>
      <dd>{{ actor }}</dd>
      <dt>Record</dt>
      <dd>
        <template v-if="entry.subject_label">{{ entry.subject_label }}</template><template v-else>–</template>
        <code v-if="entry.subject_id" class="audit-entry__id">{{ entry.subject_id }}</code>
      </dd>
      <dt>IP-reeks</dt>
      <dd>{{ entry.ip ?? '–' }}</dd>
      <dt>Details</dt>
      <dd>{{ entry.details || '–' }}</dd>
      <dt>Actiecode</dt>
      <dd>
        <code>{{ entry.action }}</code>
      </dd>
    </dl>
  </SidePanel>
</template>

<style scoped>
.audit-entry {
  display: grid;
  grid-template-columns: max-content 1fr;
  gap: 0.6rem 1.25rem;
  margin: 0;
}
.audit-entry dt {
  color: var(--av-muted);
  font-weight: 600;
}
.audit-entry dd {
  margin: 0;
  color: var(--av-ink);
  overflow-wrap: anywhere;
}
.audit-entry__id {
  display: block;
  margin-top: 0.15rem;
  font-size: 13px;
}
@media (max-width: 479px) {
  .audit-entry {
    grid-template-columns: 1fr;
    gap: 0.15rem;
  }
  .audit-entry dd {
    margin-bottom: 0.6rem;
  }
}
</style>
