<script setup lang="ts">
import { computed, onMounted, ref, shallowRef, type DeepReadonly, type Ref } from 'vue';
import { ApiError } from '@/api/errors';
import {
  addCharge,
  getBookingPayments,
  manualChargeKinds,
  paymentMethods,
  registerPayment,
  removeCharge,
  sendPaymentReminder,
  type BookingPayments,
  type ManualChargeKind,
  type PaymentMethod,
} from '@/api/payments';
import {
  ActionBar,
  AppButton,
  ConfirmDialog,
  DateInput,
  ErrorState,
  formatDate,
  formatDateTime,
  formatEuro,
  LoadingState,
  MoneyInput,
  NoticeMessage,
  SelectInput,
  showToast,
  SidePanel,
  StatusBadge,
  TextInput,
} from '@/components';
import { useSubmit } from '@/composables/useSubmit';
import { can } from '@/permissions';
import { useSession } from '@/session';

// Side panel of Betalingen: the position of one booking (total, paid, deposit and balance with their dates), the
// amounts that are due, the payments received, and the forms to register a payment or add an amount. Every change
// carries the version of the lines on screen; after a conflict (409) the panel loads the new position.
const { id } = defineProps<{ id: string }>();
const emit = defineEmits<{ close: []; changed: [] }>();

const METHOD_LABEL: Record<PaymentMethod, string> = {
  bank: 'Bankoverschrijving',
  ideal: 'iDEAL',
  contant: 'Contant',
  correctie: 'Correctie',
};
const KIND_LABEL: Record<ManualChargeKind, string> = {
  korting: 'Korting',
  annulering: 'Annuleringskosten',
  overig: 'Overig',
};
const NOTE_MAX = 500;
const DESCRIPTION_MAX = 200;

const { user } = useSession();
const data = ref<BookingPayments | null>(null);
const loadError = ref<unknown>(null);
const today = new Date().toLocaleDateString('sv-SE', { timeZone: 'Europe/Amsterdam' });

const payment = ref<{ amount: number | null; method: string; received_on: string; note: string }>({
  amount: null,
  method: 'bank',
  received_on: today,
  note: '',
});
const paymentAmountInvalid = ref(false);
const charge = ref<{ kind: string; amount: number | null; description: string }>({
  kind: 'korting',
  amount: null,
  description: '',
});
const chargeAmountInvalid = ref(false);
const removing = ref<string | null>(null);

const canSeeBooking = computed(() => can(user.value, 'aanmeldingen'));
const methodOptions = paymentMethods.map((value) => ({ value, label: METHOD_LABEL[value] }));
const kindOptions = manualChargeKinds.map((value) => ({ value, label: KIND_LABEL[value] }));
const summary = computed(() => data.value?.summary ?? null);
// After a cancellation office may have taken the price away on purpose: then there is nothing to add or to ask.
const cancelled = computed(() => data.value?.booking.status === 'geannuleerd');
const priceMissing = computed(() => summary.value !== null && !summary.value.priced && !cancelled.value);
const asksDeposit = computed(
  () =>
    !cancelled.value &&
    summary.value?.priced === true &&
    (summary.value.deposit_required_cents > 0 || (!payInFull.value && summary.value.total_cents > 0)),
);
const payInFull = computed(() => data.value?.booking.payment_choice === 'totaal');

async function load(): Promise<void> {
  loadError.value = null;
  try {
    data.value = await getBookingPayments(id);
  } catch (caught) {
    loadError.value = caught;
  }
}
onMounted(load);

/** Runs a change; after a conflict the new position is loaded so the next try starts from what is true. */
async function change(action: (version: string) => Promise<BookingPayments>, toast: string): Promise<void> {
  if (data.value === null) return;
  try {
    data.value = await action(data.value.version);
  } catch (caught) {
    if (caught instanceof ApiError && caught.status === 409) await load();
    throw caught;
  }
  showToast(toast);
  emit('changed');
}

const registerSubmit = useSubmit(async () => {
  if (payment.value.amount === null || paymentAmountInvalid.value) {
    throw new ApiError(422, 'Vul een bedrag in, bijvoorbeeld 250,00.');
  }
  const amount = payment.value.amount;
  await change(
    (version) =>
      registerPayment(
        id,
        {
          amount_cents: amount,
          method: payment.value.method as PaymentMethod,
          received_on: payment.value.received_on,
          note: payment.value.note,
        },
        version,
      ),
    'Betaling geregistreerd',
  );
  payment.value = { amount: null, method: 'bank', received_on: today, note: '' };
});

const chargeSubmit = useSubmit(async () => {
  if (charge.value.amount === null || chargeAmountInvalid.value) {
    throw new ApiError(422, 'Vul een bedrag in, bijvoorbeeld 50,00.');
  }
  const amount = charge.value.amount;
  await change(
    (version) =>
      addCharge(
        id,
        { kind: charge.value.kind as ManualChargeKind, amount_cents: amount, description: charge.value.description },
        version,
      ),
    'Bedrag toegevoegd',
  );
  charge.value = { kind: 'korting', amount: null, description: '' };
});

const removeSubmit = useSubmit(async () => {
  const chargeId = removing.value;
  removing.value = null;
  if (chargeId === null) return;
  await change((version) => removeCharge(id, chargeId, version), 'Bedrag weggehaald');
});

const reminderSubmit = useSubmit(async () => {
  data.value = await sendPaymentReminder(id);
  showToast('Herinnering verstuurd');
  emit('changed');
});

// One message at a time: a new action clears what an earlier one said, also when that was another form.
const latest = shallowRef<{ error: DeepReadonly<Ref<string | null>>; submit: () => Promise<unknown> } | null>(null);
function run(action: NonNullable<typeof latest.value>): void {
  latest.value = action;
  void action.submit();
}
const failure = computed(() => latest.value?.error.value ?? null);
</script>

<template>
  <SidePanel
    :title="data?.booking.person?.name ?? data?.booking.reference ?? 'Betalingen'"
    :subtitle="data ? data.booking.reference : undefined"
    back-label="Terug naar Betalingen"
    @close="emit('close')"
  >
    <template v-if="data" #badge>
      <StatusBadge tone="outline">{{ data.booking.status_label }}</StatusBadge>
    </template>
    <ErrorState v-if="loadError" :error="loadError" @retry="load" />
    <LoadingState v-else-if="!data || !summary" />
    <div v-else class="payment-panel">
      <NoticeMessage v-if="failure" tone="error">{{ failure }}</NoticeMessage>
      <NoticeMessage v-if="data.status_warning" tone="warning">
        {{ data.status_warning }} Pas de status zo nodig aan bij de aanmelding.
      </NoticeMessage>
      <p v-if="canSeeBooking" class="payment-link">
        <RouterLink :to="`/app/aanmeldingen/${data.booking.id}`">Naar de aanmelding</RouterLink>
      </p>

      <section aria-labelledby="payment-position">
        <h3 id="payment-position" class="payment-title">Stand</h3>
        <dl class="payment-facts">
          <dt>Betaalstatus</dt>
          <dd>
            {{ summary.state_label }}
            <StatusBadge v-if="summary.overdue" tone="danger">{{ summary.overdue }} te laat</StatusBadge>
          </dd>
          <dt>Totaal</dt>
          <dd>{{ formatEuro(summary.total_cents) }}</dd>
          <dt>Betaald</dt>
          <dd>{{ formatEuro(summary.paid_cents) }}</dd>
          <dt>Openstaand</dt>
          <dd>{{ formatEuro(summary.balance_cents) }}</dd>
          <dt v-if="priceMissing">Reissom</dt>
          <dt v-else-if="asksDeposit">
            {{ payInFull ? 'Totaalbedrag' : 'Aanbetaling' }}
          </dt>
          <dd v-if="priceMissing">
            Onbekend. Voeg hem bij Bedragen toe als Overig, met de omschrijving Reissom; tot dan wordt er niets gevraagd
          </dd>
          <dd v-else-if="asksDeposit && summary.deposit_required_cents === 0">
            Geen aanbetaling; de betaalpagina vraagt het hele openstaande bedrag
          </dd>
          <dd v-else-if="asksDeposit">
            {{ formatEuro(summary.deposit_required_cents) }} uiterlijk {{ formatDate(summary.deposit_due_on) }}
            <template v-if="summary.deposit_open_cents > 0"
              >(nog {{ formatEuro(summary.deposit_open_cents) }})</template
            >
            <template v-else>(voldaan)</template>
          </dd>
          <template v-if="!payInFull && summary.priced && !cancelled">
            <dt>Restant uiterlijk</dt>
            <dd>{{ summary.balance_due_on ? formatDate(summary.balance_due_on) : 'geen vertrekdatum' }}</dd>
          </template>
        </dl>
      </section>

      <section aria-labelledby="payment-charges">
        <h3 id="payment-charges" class="payment-title">Bedragen</h3>
        <ul class="payment-lines">
          <li v-for="line in data.charges" :key="line.id" class="payment-line">
            <span class="payment-line__text">
              {{ line.kind_label }}<template v-if="line.description"> · {{ line.description }}</template>
            </span>
            <span class="payment-line__amount">{{ formatEuro(line.amount_cents) }}</span>
            <AppButton variant="outline" @click="removing = line.id">
              Weghalen<span class="visually-hidden"> {{ line.kind_label }}</span>
            </AppButton>
          </li>
        </ul>
        <details v-if="data.removed_charges.length > 0" class="payment-removed">
          <summary>Weggehaalde bedragen ({{ data.removed_charges.length }})</summary>
          <ul class="payment-lines">
            <li v-for="line in data.removed_charges" :key="line.id" class="payment-line payment-line--removed">
              <span class="payment-line__text">
                {{ line.kind_label }}<template v-if="line.description"> · {{ line.description }}</template>
                <small>
                  weggehaald<template v-if="line.removed_at"> op {{ formatDateTime(line.removed_at) }}</template
                  ><template v-if="line.removed_by_name"> door {{ line.removed_by_name }}</template>
                </small>
              </span>
              <span class="payment-line__amount">{{ formatEuro(line.amount_cents) }}</span>
            </li>
          </ul>
        </details>
        <form class="payment-form" aria-label="Bedrag toevoegen" @submit.prevent="run(chargeSubmit)">
          <SelectInput
            v-model="charge.kind"
            label="Soort"
            :options="kindOptions"
            :error="chargeSubmit.fieldError('kind')"
          />
          <MoneyInput
            v-model="charge.amount"
            v-model:invalid="chargeAmountInvalid"
            label="Bedrag"
            :error="chargeSubmit.fieldError('amount_cents')"
          />
          <TextInput
            v-model="charge.description"
            label="Omschrijving"
            :maxlength="DESCRIPTION_MAX"
            :error="chargeSubmit.fieldError('description')"
          />
          <ActionBar>
            <AppButton type="submit" variant="secondary" icon="plus" :busy="chargeSubmit.busy.value"
              >Bedrag toevoegen</AppButton
            >
          </ActionBar>
        </form>
      </section>

      <section v-if="data.online.enabled || data.online.payments.length > 0" aria-labelledby="payment-online">
        <h3 id="payment-online" class="payment-title">Online betalen</h3>
        <p v-if="data.online.pay_link" class="payment-online__link">
          Betaallink van deze aanmelding:
          <a :href="data.online.pay_link" target="_blank" rel="noopener noreferrer">{{ data.online.pay_link }}</a>
        </p>
        <p v-else class="payment-empty">Online betalen staat uit; er is geen betaallink.</p>
        <ul v-if="data.online.payments.length > 0" class="payment-lines">
          <li v-for="line in data.online.payments" :key="line.id" class="payment-line">
            <span class="payment-line__text">
              {{ formatDateTime(line.created_at) }} · {{ line.kind }}
              <small>{{ line.status_label }}</small>
            </span>
            <span class="payment-line__amount">{{ formatEuro(line.amount_cents) }}</span>
          </li>
        </ul>
      </section>

      <section aria-labelledby="payment-reminders">
        <h3 id="payment-reminders" class="payment-title">Herinneringen</h3>
        <p v-if="data.reminders.items.length === 0" class="payment-empty">Nog geen herinnering gestuurd.</p>
        <ul v-else class="payment-lines">
          <li v-for="line in data.reminders.items" :key="line.id" class="payment-line">
            <span class="payment-line__text">
              {{ formatDateTime(line.created_at) }} · {{ line.kind }}
              <small>{{
                line.trigger === 'automatisch' ? 'automatisch' : `door ${line.created_by_name ?? 'onbekend'}`
              }}</small>
            </span>
          </li>
        </ul>
        <ActionBar v-if="summary.balance_cents > 0 && data.booking.status !== 'geannuleerd'">
          <AppButton
            type="button"
            icon="mail"
            :disabled="!data.reminders.can_send"
            :busy="reminderSubmit.busy.value"
            @click="run(reminderSubmit)"
          >
            Herinnering sturen
          </AppButton>
        </ActionBar>
        <p v-if="!data.reminders.can_send" class="payment-empty">
          Er is geen mailserver ingesteld (Instellingen > E-mail).
        </p>
      </section>

      <section aria-labelledby="payment-received">
        <h3 id="payment-received" class="payment-title">Ontvangen betalingen</h3>
        <p v-if="data.payments.length === 0" class="payment-empty">Nog geen betalingen ontvangen.</p>
        <ul v-else class="payment-lines">
          <li v-for="line in data.payments" :key="line.id" class="payment-line">
            <span class="payment-line__text">
              {{ formatDate(line.received_on) }} · {{ line.method_label
              }}<template v-if="line.online"> (online)</template>
              <small v-if="line.note">{{ line.note }}</small>
              <small v-if="line.created_by_name">geregistreerd door {{ line.created_by_name }}</small>
            </span>
            <span class="payment-line__amount">{{ formatEuro(line.amount_cents) }}</span>
          </li>
        </ul>
        <form class="payment-form" aria-label="Betaling registreren" @submit.prevent="run(registerSubmit)">
          <MoneyInput
            v-model="payment.amount"
            v-model:invalid="paymentAmountInvalid"
            label="Bedrag"
            help="Een terugbetaling of correctie geef je met een minteken."
            :error="registerSubmit.fieldError('amount_cents')"
          />
          <SelectInput
            v-model="payment.method"
            label="Wijze"
            :options="methodOptions"
            :error="registerSubmit.fieldError('method')"
          />
          <DateInput
            v-model="payment.received_on"
            label="Ontvangen op"
            :max="today"
            :error="registerSubmit.fieldError('received_on')"
          />
          <TextInput
            v-model="payment.note"
            label="Toelichting"
            :maxlength="NOTE_MAX"
            :error="registerSubmit.fieldError('note')"
          />
          <ActionBar>
            <AppButton type="submit" icon="check" :busy="registerSubmit.busy.value">Betaling registreren</AppButton>
          </ActionBar>
        </form>
      </section>
    </div>
    <ConfirmDialog
      :open="removing !== null"
      title="Bedrag weghalen?"
      confirm-label="Weghalen"
      danger
      @confirm="run(removeSubmit)"
      @cancel="removing = null"
    >
      Het bedrag telt niet meer mee, maar blijft zichtbaar onder de weggehaalde bedragen.
    </ConfirmDialog>
  </SidePanel>
</template>

<style scoped>
.payment-panel {
  display: grid;
  gap: 1.5rem;
}
.payment-title {
  margin: 0 0 0.5rem;
  font-size: 1rem;
}
.payment-link {
  margin: 0;
}
.payment-facts {
  display: grid;
  grid-template-columns: minmax(8rem, auto) 1fr;
  gap: 0.4rem 1rem;
  margin: 0;
}
.payment-facts dt {
  color: var(--av-muted);
}
.payment-facts dd {
  margin: 0;
  overflow-wrap: anywhere;
}
.payment-lines {
  display: grid;
  gap: 0.5rem;
  margin: 0 0 1rem;
  padding: 0;
  list-style: none;
}
.payment-line {
  display: grid;
  grid-template-columns: 1fr auto auto;
  align-items: center;
  gap: 0.25rem 0.75rem;
}
.payment-line__text {
  display: grid;
  overflow-wrap: anywhere;
}
.payment-line__text small {
  color: var(--av-muted);
}
.payment-line__amount {
  font-variant-numeric: tabular-nums;
  font-weight: 600;
  text-align: right;
}
.payment-line--removed {
  grid-template-columns: 1fr auto;
  color: var(--av-muted);
  text-decoration: line-through;
}
.payment-line--removed small {
  text-decoration: none;
}
.payment-removed {
  margin: 0 0 1rem;
}
.payment-empty {
  margin: 0 0 1rem;
  color: var(--av-muted);
}
.payment-form {
  display: grid;
  gap: 0.75rem;
}
@media (max-width: 719px) {
  .payment-facts {
    grid-template-columns: 1fr;
    gap: 0.1rem;
  }
  .payment-facts dd {
    margin-bottom: 0.5rem;
  }
  .payment-line {
    grid-template-columns: 1fr auto;
  }
}
</style>
