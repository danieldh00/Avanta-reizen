<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { RouterLink, useRoute } from 'vue-router';
import { getPayPage, getPayStatus, startOnlinePayment, type PayPage, type PayStatus } from '@/api/pay';
import { ApiError } from '@/api/errors';
import { AppButton, NoticeMessage } from '@/components';
import { formatDate, formatEuro } from '@/components/format';
import { useSubmit } from '@/composables/useSubmit';

// /betalen/<link>: the payment page of a visitor, and /betalen/<link>/klaar: where Mollie sends the visitor back.
// Public routes; the link from the mail is the proof. The visitor never sees more than the reference, trip and term.
const props = withDefaults(defineProps<{ returned?: boolean }>(), { returned: false });
const route = useRoute();
const link = computed(() => (typeof route.params.link === 'string' ? route.params.link : ''));

const page = ref<PayPage | null>(null);
const status = ref<PayStatus | null>(null);
const problem = ref<string | null>(null);
const loading = ref(true);

function describeFailure(error: unknown): string {
  return error instanceof ApiError ? error.message : 'Er ging iets mis. Probeer het later opnieuw.';
}

onMounted(async () => {
  try {
    page.value = await getPayPage(link.value);
    if (props.returned) status.value = await getPayStatus(link.value);
  } catch (error) {
    problem.value = describeFailure(error);
  } finally {
    loading.value = false;
  }
});

const pay = useSubmit(async () => {
  window.location.assign(await startOnlinePayment(link.value));
});

const paid = computed(() => status.value?.state === 'paid');
const nothingOpen = computed(() => page.value !== null && page.value.kind === '');
// The visitor left the bank page, or never got there: Mollie has a payment that nobody has paid (or none at all).
const unpaid = computed(
  () => props.returned && !nothingOpen.value && [null, 'starting', 'open'].includes(status.value?.state ?? null),
);
</script>

<template>
  <main class="pay">
    <p class="pay__brand">Avanta Reizen</p>
    <h1>Online betalen</h1>
    <p v-if="loading">Even geduld…</p>
    <NoticeMessage v-else-if="problem" tone="error">{{ problem }}</NoticeMessage>
    <template v-else-if="page">
      <dl class="pay__facts">
        <dt>Aanmelding</dt>
        <dd>{{ page.reference }}</dd>
        <template v-if="page.trip_title">
          <dt>Reis</dt>
          <dd>
            {{ page.trip_title
            }}<template v-if="page.departure_date"> ({{ formatDate(page.departure_date) }})</template>
          </dd>
        </template>
        <template v-if="!nothingOpen">
          <dt>{{ page.kind_label }}</dt>
          <dd>{{ formatEuro(page.amount_cents) }}</dd>
          <template v-if="page.due_on">
            <dt>Uiterlijk</dt>
            <dd>{{ formatDate(page.due_on) }}</dd>
          </template>
        </template>
      </dl>

      <NoticeMessage v-if="paid" tone="success"> Bedankt, je betaling is ontvangen. </NoticeMessage>
      <NoticeMessage v-else-if="unpaid" tone="info">
        We hebben nog geen betaling ontvangen. Heb je niet betaald, probeer het dan opnieuw. Heb je wel betaald, laad
        deze pagina dan over een paar minuten opnieuw.
      </NoticeMessage>
      <NoticeMessage v-else-if="status && !status.retry && returned" tone="info">
        Je betaling wordt nog verwerkt ({{ status.label ?? 'in behandeling' }}). Dit kan even duren; laad deze pagina
        later opnieuw om te zien of hij is ontvangen.
      </NoticeMessage>
      <NoticeMessage v-else-if="status?.retry" tone="warning">
        De betaling is niet gelukt ({{ status.label }}). Je kunt het opnieuw proberen.
      </NoticeMessage>

      <NoticeMessage v-if="page.message" tone="info">{{ page.message }}</NoticeMessage>
      <NoticeMessage v-if="pay.error.value" tone="error">{{ pay.error.value }}</NoticeMessage>

      <AppButton v-if="page.can_pay && !paid" :busy="pay.busy.value" @click="pay.submit">Betalen met iDEAL</AppButton>
      <p v-if="returned && !paid && page.can_pay">
        <RouterLink :to="`/betalen/${link}`">Terug naar de betaalpagina</RouterLink>
      </p>
    </template>
  </main>
</template>

<style scoped>
.pay {
  max-width: 32rem;
  margin: 0 auto;
  padding: 2rem 1rem;
  display: grid;
  gap: 1rem;
}
.pay__brand {
  color: var(--av-muted);
  margin: 0;
}
.pay__facts {
  display: grid;
  grid-template-columns: max-content 1fr;
  gap: 0.25rem 1rem;
  margin: 0;
}
.pay__facts dt {
  color: var(--av-muted);
}
.pay__facts dd {
  margin: 0;
}
</style>
