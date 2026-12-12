<script setup lang="ts">
import { useId } from 'vue';
import AppButton from './AppButton.vue';
import AppIcon from './AppIcon.vue';

/**
 * A shielded block of special personal data (GDPR art. 9, identity documents). The contents stay hidden until the
 * user presses Toon; that is a request the server records in the audit log, so the view emits `reveal` and passes the
 * opened data back through `revealed`. Without the right the block only says whether it is filled.
 */
defineProps<{
  title: string;
  filled: boolean;
  canView: boolean;
  revealed?: boolean;
  busy?: boolean;
  /** Extra line under the title, for example the state of the consent. */
  note?: string | undefined;
  error?: string | undefined;
}>();

const emit = defineEmits<{ reveal: []; hide: [] }>();

const titleId = useId();
</script>

<template>
  <section class="sensitive-block" :class="{ 'sensitive-block--open': revealed }" :aria-labelledby="titleId">
    <header class="sensitive-block__head">
      <AppIcon name="lock" class="sensitive-block__icon" />
      <div class="sensitive-block__titles">
        <h3 :id="titleId" class="sensitive-block__title">{{ title }}</h3>
        <p class="sensitive-block__state">
          <template v-if="!filled">Niet ingevuld</template>
          <template v-else-if="!canView">Ingevuld; je hebt geen recht om dit in te zien</template>
          <template v-else-if="!revealed">Afgeschermd; inzien wordt vastgelegd</template>
          <template v-else>Zichtbaar; inzien is vastgelegd</template>
        </p>
        <p v-if="note" class="sensitive-block__note">{{ note }}</p>
      </div>
      <AppButton
        v-if="canView && (filled || revealed)"
        variant="outline"
        :busy="busy"
        @click="revealed ? emit('hide') : emit('reveal')"
        >{{ revealed ? 'Verberg' : 'Toon' }}</AppButton
      >
    </header>
    <p v-if="error" class="sensitive-block__error" role="alert">{{ error }}</p>
    <div v-if="revealed" class="sensitive-block__body"><slot /></div>
    <div v-if="$slots.actions" class="sensitive-block__actions"><slot name="actions" /></div>
  </section>
</template>

<style scoped>
.sensitive-block {
  border: 1px solid var(--av-line);
  border-radius: var(--av-radius-large);
  background: var(--av-surface-alt);
}
.sensitive-block--open {
  background: var(--av-surface);
  border-color: var(--av-line-strong);
}
.sensitive-block__head {
  display: flex;
  align-items: flex-start;
  gap: 0.75rem;
  padding: 0.75rem 1rem;
}
.sensitive-block__icon {
  flex: none;
  margin-top: 0.15rem;
  color: var(--av-muted);
}
.sensitive-block__titles {
  flex: 1;
  min-width: 0;
}
.sensitive-block__title {
  margin: 0;
  font-size: 15px;
  font-weight: 600;
  color: var(--av-ink);
}
.sensitive-block__state,
.sensitive-block__note {
  margin: 0.1rem 0 0;
  font-size: 13px;
  color: var(--av-muted);
}
.sensitive-block__error {
  margin: 0;
  padding: 0 1rem 0.75rem;
  font-size: 14px;
  color: var(--av-danger);
}
.sensitive-block__body,
.sensitive-block__actions {
  padding: 0.75rem 1rem;
  border-top: 1px solid var(--av-line);
}
</style>
