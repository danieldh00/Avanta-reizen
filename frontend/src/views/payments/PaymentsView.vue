<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import {
  listPayments,
  paymentsExportUrl,
  PAYMENTS_PAGE_SIZE,
  type PaymentPage,
  type PaymentRow,
  type PaymentView,
} from '@/api/payments';
import {
  DataList,
  ExportButton,
  FilterChips,
  formatDate,
  formatEuro,
  ListPagination,
  NoticeMessage,
  PageHeader,
  SplitView,
  StatusBadge,
  type BadgeTone,
  type DataColumn,
} from '@/components';
import PaymentPanel from './PaymentPanel.vue';

// Betalingen (right `betalingen`): which bookings still have to pay, are late or paid too much, with the same
// selection as an Excel file. A row opens the payments of that booking in the side panel.
const route = useRoute();
const router = useRouter();
const BASE = '/app/betalingen';

const result = ref<PaymentPage | null>(null);
const loading = ref(true);
const loadError = ref<unknown>(null);
const view = ref<string>('open');
const page = ref(1);
let ticket = 0;

const STATE_TONE: Record<string, BadgeTone> = {
  geen: 'neutral',
  open: 'info',
  aanbetaald: 'warning',
  betaald: 'success',
  teveel: 'danger',
};

const columns: DataColumn<PaymentRow>[] = [
  { key: 'booking', label: 'Aanmelding' },
  { key: 'trip', label: 'Reis', priority: 'low' },
  { key: 'state', label: 'Betaalstatus' },
  { key: 'balance', label: 'Openstaand', align: 'end' },
];

const openId = computed(() => (typeof route.params.id === 'string' ? route.params.id : null));
const chips = computed(() => (result.value?.views ?? []).map((each) => ({ value: each.value, label: each.label })));
const current = computed<PaymentView>(() =>
  ['open', 'te-laat', 'teveel', 'alles'].includes(view.value) ? (view.value as PaymentView) : 'open',
);
const exportHref = computed(() => paymentsExportUrl(current.value));
const subtitle = computed(() =>
  result.value
    ? `${String(result.value.total)} aanmeldingen · openstaand ${formatEuro(result.value.outstanding_cents)}`
    : undefined,
);

async function load(): Promise<void> {
  const own = ++ticket;
  loading.value = true;
  loadError.value = null;
  try {
    const loaded = await listPayments({ view: current.value, page: page.value });
    if (own === ticket) result.value = loaded;
  } catch (caught) {
    if (own === ticket) loadError.value = caught;
  } finally {
    if (own === ticket) loading.value = false;
  }
}

watch(page, load, { immediate: true });
watch(view, () => {
  if (page.value === 1) void load();
  else page.value = 1;
});

const open = (id: string) => router.push(`${BASE}/${id}`);
const close = () => router.push(BASE);
</script>

<template>
  <SplitView :panel-open="openId !== null">
    <PageHeader title="Betalingen" :subtitle="subtitle">
      <template #actions>
        <ExportButton :href="exportHref" />
      </template>
    </PageHeader>
    <NoticeMessage v-if="result?.truncated" tone="warning">
      Er zijn meer aanmeldingen dan hier staan. Het overzicht toont de eerste 5.000.
    </NoticeMessage>
    <FilterChips v-model="view" :chips="chips" label="Weergave" />
    <DataList
      :columns="columns"
      :rows="result?.items ?? []"
      :row-key="(row) => row.id"
      caption="Betalingen per aanmelding"
      :selected-key="openId"
      :loading="loading && !result"
      :error="loadError"
      :compact="openId !== null"
      empty-text="Geen aanmeldingen in deze weergave"
      @select="open($event.id)"
      @retry="load"
    >
      <template #cell-booking="{ row }">
        <strong class="payments-name">{{ row.person_name || row.reference }}</strong>
        <span class="payments-sub">{{ row.reference }}</span>
      </template>
      <template #cell-trip="{ row }">
        <template v-if="row.trip">
          <span class="payments-trip">{{ row.trip.title }}</span>
          <span class="payments-sub">vertrek {{ formatDate(row.trip.departure_date) }}</span>
        </template>
        <template v-else>-</template>
      </template>
      <template #cell-state="{ row }">
        <StatusBadge :tone="STATE_TONE[row.summary.state] ?? 'neutral'">{{ row.summary.state_label }}</StatusBadge>
        <StatusBadge v-if="row.summary.overdue" tone="danger">{{ row.summary.overdue }} te laat</StatusBadge>
      </template>
      <template #cell-balance="{ row }">{{ formatEuro(row.summary.balance_cents) }}</template>
      <template #card="{ row }">
        <span class="payments-card">
          <strong class="payments-name">{{ row.person_name || row.reference }}</strong>
          <span class="payments-amount">{{ formatEuro(row.summary.balance_cents) }}</span>
          <span class="payments-sub">
            {{ row.reference }} · {{ row.summary.state_label
            }}<template v-if="row.summary.overdue"> · {{ row.summary.overdue }} te laat</template>
          </span>
        </span>
      </template>
      <template #footer>
        <ListPagination v-if="result" v-model:page="page" :total="result.total" :page-size="PAYMENTS_PAGE_SIZE" />
      </template>
    </DataList>
    <template #panel>
      <PaymentPanel v-if="openId" :id="openId" :key="openId" @close="close" @changed="load" />
    </template>
  </SplitView>
</template>

<style scoped>
.payments-name {
  display: block;
  color: var(--av-ink);
  font-weight: 600;
}
.payments-trip {
  display: block;
  overflow-wrap: anywhere;
}
.payments-sub {
  display: block;
  font-size: 13px;
  color: var(--av-muted);
  overflow-wrap: anywhere;
}
.payments-card {
  display: grid;
  grid-template-columns: 1fr auto;
  align-items: start;
  gap: 0.15rem 0.75rem;
}
.payments-card .payments-sub {
  grid-column: 1 / -1;
}
.payments-amount {
  font-variant-numeric: tabular-nums;
  font-weight: 600;
}
</style>
