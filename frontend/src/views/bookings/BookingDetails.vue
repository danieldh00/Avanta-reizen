<script setup lang="ts">
import { computed } from 'vue';
import { RouterLink } from 'vue-router';
import type { Booking } from '@/api/bookings';
import { canEverywhere } from '@/permissions';
import { useSession } from '@/session';
import { formatDate, formatDateTime, formatEuro, StatusBadge } from '@/components';

// The facts of a booking (read only): participant, trip, how it came in, the answers on the form and the costs. Name,
// address and special data stay with the participant; the link opens them in Deelnemers.
const { booking } = defineProps<{ booking: Booking }>();

// A tour leader sees the name; the participants themselves are in Deelnemerslijsten.
const { user } = useSession();
const opensPersons = computed(() => canEverywhere(user.value, 'deelnemers'));

const PAYMENT: Record<string, string> = { aanbetaling: 'Aanbetaling', totaal: 'Totaalbedrag in één keer' };

const yesNo = (value: boolean) => (value ? 'Ja' : 'Nee');
const charges = computed(() => booking.charges.filter((charge) => !charge.removed));
const total = computed(() => charges.value.reduce((sum, charge) => sum + charge.amount_cents, 0));
const driver = computed(() => {
  if (!booking.driver_interest) return 'Nee';
  const parts = [booking.driver_before ? 'eerder chauffeur geweest' : 'nog niet eerder chauffeur', booking.driver_when];
  return `Ja, ${parts.filter((part) => part !== '').join('; ')}`;
});
</script>

<template>
  <div class="booking-details">
    <dl class="booking-facts">
      <dt>Deelnemer</dt>
      <dd>
        <RouterLink v-if="booking.person && opensPersons" :to="`/app/deelnemers/${booking.person.id}`">{{
          booking.person.name
        }}</RouterLink>
        <span v-else>{{ booking.person?.name ?? 'Onbekende deelnemer' }}</span>
        <StatusBadge v-if="booking.person?.anonymized" tone="cancelled">Gewist</StatusBadge>
      </dd>
      <dt>Reis</dt>
      <dd>
        {{ booking.trip?.title ?? 'Onbekende reis'
        }}<template v-if="booking.trip"> · vertrek {{ formatDate(booking.trip.departure_date) }}</template>
      </dd>
      <dt>Kenmerk</dt>
      <dd>{{ booking.reference }}</dd>
      <dt>Binnengekomen</dt>
      <dd>{{ booking.source_label }}, {{ formatDateTime(booking.created_at) }}</dd>
      <template v-if="booking.internal">
        <dt>Betaalkeuze</dt>
        <dd>{{ PAYMENT[booking.payment_choice] ?? booking.payment_choice }}</dd>
      </template>
      <dt>Reist samen met</dt>
      <dd>{{ booking.travel_with || '-' }}</dd>
      <dt>Eerder meegeweest</dt>
      <dd>{{ yesNo(booking.earlier_trip) }}</dd>
      <dt>Creditcard</dt>
      <dd>{{ yesNo(booking.credit_card) }}</dd>
      <dt>Chauffeur</dt>
      <dd>{{ driver }}</dd>
      <template v-if="booking.cancelled_at">
        <dt>Geannuleerd</dt>
        <dd>
          {{ formatDateTime(booking.cancelled_at) }}{{ booking.cancel_reason ? `: ${booking.cancel_reason}` : '' }}
        </dd>
      </template>
    </dl>
    <section v-if="booking.internal" class="booking-costs" aria-labelledby="booking-costs-title">
      <h3 id="booking-costs-title" class="booking-costs__title">Kosten</h3>
      <ul class="booking-costs__list">
        <li v-for="charge in charges" :key="charge.id" class="booking-costs__item">
          <span>{{ charge.description || charge.label }}</span>
          <span>{{ formatEuro(charge.amount_cents) }}</span>
        </li>
        <li class="booking-costs__item booking-costs__item--total">
          <span>Totaal</span>
          <span>{{ formatEuro(total) }}</span>
        </li>
      </ul>
      <p v-if="booking.deposit_required_cents !== null" class="booking-costs__deposit">
        Eerst te betalen (aanbetaling): {{ formatEuro(booking.deposit_required_cents) }}
      </p>
    </section>
  </div>
</template>

<style scoped>
.booking-details {
  display: grid;
  gap: 1.25rem;
}
.booking-facts {
  display: grid;
  grid-template-columns: minmax(8rem, auto) 1fr;
  gap: 0.4rem 1rem;
  margin: 0;
}
.booking-facts dt {
  color: var(--av-muted);
}
.booking-facts dd {
  margin: 0;
  overflow-wrap: anywhere;
}
.booking-costs__title {
  margin: 0 0 0.5rem;
  font-size: 1rem;
}
.booking-costs__list {
  display: grid;
  gap: 0.25rem;
  margin: 0;
  padding: 0;
  list-style: none;
}
.booking-costs__item {
  display: flex;
  justify-content: space-between;
  gap: 1rem;
}
.booking-costs__item--total {
  padding-top: 0.25rem;
  border-top: 1px solid var(--av-line);
  font-weight: 600;
}
.booking-costs__deposit {
  margin: 0.5rem 0 0;
  font-size: 13px;
  color: var(--av-muted);
}
@media (max-width: 719px) {
  .booking-facts {
    grid-template-columns: 1fr;
    gap: 0.1rem;
  }
  .booking-facts dd {
    margin-bottom: 0.5rem;
  }
}
</style>
