<script setup lang="ts">
import { ref } from 'vue';
import { sendTestMail } from '@/api/mail';
import { AppButton, NoticeMessage } from '@/components';
import { useSubmit } from '@/composables/useSubmit';

// Under Instellingen > E-mail > Mailserver: send a test mail with the saved settings. The answer says whether it
// worked, or what to check; it never shows the server's own reply.
const result = ref<string | null>(null);

const send = useSubmit(async () => {
  result.value = null;
  result.value = await sendTestMail();
});
</script>

<template>
  <section class="test-mail" aria-labelledby="test-mail-title">
    <h3 id="test-mail-title" class="test-mail__title">Testmail</h3>
    <p class="test-mail__intro">
      Verstuurt meteen een mail naar je eigen e-mailadres, met de opgeslagen instellingen en de mail-opmaak. Sla
      wijzigingen eerst op.
    </p>
    <div class="test-mail__row">
      <AppButton variant="outline" icon="mail" :busy="send.busy.value" @click="send.submit"
        >Testmail versturen</AppButton
      >
    </div>
    <NoticeMessage v-if="result" tone="success">{{ result }}</NoticeMessage>
    <NoticeMessage v-else-if="send.error.value" tone="error">{{ send.error.value }}</NoticeMessage>
  </section>
</template>

<style scoped>
.test-mail {
  display: grid;
  gap: 0.75rem;
  padding: 1rem;
  border: 1px solid var(--av-line);
  border-radius: var(--av-radius);
  background: var(--av-surface);
}
.test-mail__title {
  margin: 0;
  font-size: 16px;
  color: var(--av-ink);
}
.test-mail__intro {
  margin: 0;
  color: var(--av-text);
}
.test-mail__row {
  display: flex;
}
</style>
