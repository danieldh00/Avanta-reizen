<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { RouterLink } from 'vue-router';
import { getOverview, type GuideTrip, type Overview, type OverviewDeparture } from '@/api/overview';
import {
  DataList,
  ErrorState,
  LoadingState,
  NoticeMessage,
  PageContainer,
  PageHeader,
  StatusBadge,
  formatDate,
  formatDateTime,
  type DataColumn,
} from '@/components';
import { useSession } from '@/session';

// Overview of the CRM: "Te doen" tiles, the next departures, the latest changes to bookings and, for a trip leader,
// their own departures. Every part is filled in by the server for the rights of the role; a part that failed shows a
// notice and the rest keeps working.
const overview = ref<Overview | null>(null);
const loadError = ref<unknown>(null);
const { user } = useSession();

const departureColumns: DataColumn<OverviewDeparture>[] = [
  { key: 'departure_date', label: 'Vertrek', value: (trip) => formatDate(trip.departure_date) },
  { key: 'title', label: 'Reis', value: (trip) => (trip.code ? `${trip.title} (${trip.code})` : trip.title) },
  { key: 'places', label: 'Plaatsen' },
];

const guideColumns: DataColumn<GuideTrip>[] = [
  {
    key: 'dates',
    label: 'Datum',
    value: (trip) => `${formatDate(trip.departure_date)} t/m ${formatDate(trip.return_date)}`,
  },
  { key: 'title', label: 'Reis', value: (trip) => (trip.code ? `${trip.title} (${trip.code})` : trip.title) },
  { key: 'participant_count', label: 'Deelnemers', align: 'end', value: (trip) => trip.participant_count },
  { key: 'window', label: 'Bijzondere gegevens' },
];

const guideTiles = computed(() => {
  const trips = overview.value?.guide?.trips ?? [];
  return [
    { label: 'Vertrekken', count: trips.length },
    { label: 'Deelnemers', count: trips.reduce((total, trip) => total + trip.participant_count, 0) },
    { label: 'Venster open', count: trips.filter((trip) => trip.in_window).length },
    { label: 'Vertrek binnen 30 dagen', count: trips.filter((trip) => trip.departs_soon).length },
  ];
});

const empty = computed(
  () =>
    overview.value !== null &&
    overview.value.todo.length === 0 &&
    overview.value.departures === null &&
    overview.value.activity === null &&
    overview.value.guide === null,
);

function seats(trip: OverviewDeparture): string {
  return trip.capacity === null
    ? `${String(trip.booked)} bezet`
    : `${String(trip.booked)} van ${String(trip.capacity)}`;
}

function countText(count: number | null, atLeast: boolean): string {
  if (count === null) return '?';
  return atLeast ? `${String(count)}+` : String(count);
}

async function load(): Promise<void> {
  loadError.value = null;
  overview.value = null;
  try {
    overview.value = await getOverview();
  } catch (caught) {
    loadError.value = caught;
  }
}

onMounted(load);
</script>

<template>
  <PageContainer>
    <PageHeader title="Overzicht" :subtitle="user ? `Welkom, ${user.name}.` : undefined" />
    <ErrorState v-if="loadError" :error="loadError" @retry="load" />
    <LoadingState v-else-if="!overview" />
    <div v-else class="overview">
      <p v-if="empty">Voor jouw rol is er hier niets te tonen. Gebruik het menu om verder te gaan.</p>

      <section v-if="overview.todo.length" class="overview__panel" aria-labelledby="overview-todo">
        <h2 id="overview-todo">Te doen</h2>
        <ul class="overview__tiles">
          <li v-for="tile in overview.todo" :key="tile.key">
            <RouterLink
              class="overview__tile"
              :class="{ 'overview__tile--open': (tile.count ?? 0) > 0 }"
              :to="tile.href"
              :title="tile.count === null ? 'Dit aantal kon niet worden geladen' : undefined"
            >
              <span class="overview__count">{{ countText(tile.count, tile.at_least) }}</span>
              <span>{{ tile.label }}</span>
            </RouterLink>
          </li>
        </ul>
      </section>

      <section v-if="overview.guide" class="overview__panel" aria-labelledby="overview-guide">
        <h2 id="overview-guide">Mijn vertrekken</h2>
        <p v-if="!overview.guide.guide_name">
          Je account hangt nog niet aan een reisleidersprofiel, dus er zijn nog geen vertrekken te tonen. Vraag de
          beheerder om je profiel te koppelen (Gebruikers).
        </p>
        <template v-else>
          <ul class="overview__tiles">
            <li v-for="tile in guideTiles" :key="tile.label">
              <RouterLink
                class="overview__tile"
                :class="{ 'overview__tile--open': tile.count > 0 }"
                to="/app/deelnemerslijsten"
              >
                <span class="overview__count">{{ tile.count }}</span>
                <span>{{ tile.label }}</span>
              </RouterLink>
            </li>
          </ul>
          <DataList
            :columns="guideColumns"
            :rows="overview.guide.trips"
            :row-key="(trip) => trip.id"
            caption="Mijn vertrekken"
            readonly
            empty-text="Er staan geen vertrekken op je naam."
          >
            <template #cell-window="{ row }">
              <StatusBadge :tone="row.in_window ? 'success' : 'neutral'">{{
                row.in_window ? 'Open' : 'Nog dicht'
              }}</StatusBadge>
              {{ row.in_window ? `t/m ${formatDate(row.closes_on)}` : `opent ${formatDate(row.opens_on)}` }}
            </template>
          </DataList>
          <p class="overview__help">
            Naam, mobiel en e-mail van je deelnemers kun je altijd downloaden bij
            <RouterLink to="/app/deelnemerslijsten">Deelnemerslijsten</RouterLink>. Identiteits- en gezondheidsgegevens
            alleen in het venster, {{ overview.guide.window }}. Elke download wordt gelogd.
          </p>
        </template>
      </section>

      <div class="overview__columns">
        <section
          v-if="overview.departures || overview.failed.includes('departures')"
          class="overview__panel"
          aria-labelledby="overview-departures"
        >
          <h2 id="overview-departures">Komende vertrekken</h2>
          <NoticeMessage v-if="!overview.departures" tone="warning">
            Dit onderdeel kon niet worden geladen. Probeer het later opnieuw.
          </NoticeMessage>
          <DataList
            v-else
            :columns="departureColumns"
            :rows="overview.departures"
            :row-key="(trip) => trip.id"
            caption="Komende vertrekken"
            readonly
            empty-text="Er staan geen vertrekken gepland."
          >
            <template #cell-title="{ row }">
              {{ row.code ? `${row.title} (${row.code})` : row.title }}
              <StatusBadge v-if="!row.published" tone="outline">Concept</StatusBadge>
            </template>
            <template #cell-places="{ row }">
              {{ seats(row) }}
              <StatusBadge v-if="row.fully_booked" tone="warning">Volgeboekt</StatusBadge>
            </template>
          </DataList>
        </section>

        <section
          v-if="overview.activity || overview.failed.includes('activity')"
          class="overview__panel"
          aria-labelledby="overview-activity"
        >
          <h2 id="overview-activity">Recente activiteit</h2>
          <NoticeMessage v-if="!overview.activity" tone="warning">
            Dit onderdeel kon niet worden geladen. Probeer het later opnieuw.
          </NoticeMessage>
          <p v-else-if="overview.activity.length === 0">Nog geen wijzigingen aan aanmeldingen.</p>
          <ol v-else class="overview__activity">
            <li v-for="event in overview.activity" :key="`${event.booking_id}-${event.created_at}`">
              <RouterLink :to="`/app/aanmeldingen/${event.booking_id}`">{{ event.reference }}</RouterLink>:
              {{ event.description }}
              <span class="overview__meta">
                {{ formatDateTime(event.created_at) }}{{ event.actor_name ? ` · ${event.actor_name}` : '' }}
              </span>
            </li>
          </ol>
        </section>
      </div>
    </div>
  </PageContainer>
</template>

<style scoped>
.overview {
  display: grid;
  gap: 1.25rem;
  min-width: 0;
}
.overview__panel {
  min-width: 0;
  padding: 1rem;
  background: var(--av-surface);
  border-radius: var(--av-radius);
  box-shadow: inset 0 0 0 1px var(--av-line);
}
.overview__panel h2 {
  margin: 0 0 0.75rem;
  font-size: 1.1rem;
}
.overview__columns {
  display: grid;
  gap: 1.25rem;
  min-width: 0;
}
@media (min-width: 1100px) {
  .overview__columns {
    grid-template-columns: minmax(0, 7fr) minmax(16rem, 3fr);
    align-items: start;
  }
}
.overview__tiles {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(11rem, 1fr));
  gap: 0.75rem;
  margin: 0 0 1rem;
  padding: 0;
  list-style: none;
}
.overview__tile {
  display: flex;
  flex-direction: column;
  gap: 0.15rem;
  height: 100%;
  padding: 0.75rem 1rem;
  border-radius: var(--av-radius);
  color: var(--av-ink);
  text-decoration: none;
  box-shadow: inset 0 0 0 1px var(--av-line-strong);
}
.overview__tile--open {
  box-shadow: inset 0 0 0 2px var(--av-accent);
}
.overview__count {
  font-size: 1.8rem;
  font-weight: 700;
  line-height: 1.1;
}
.overview__activity {
  display: grid;
  gap: 0.6rem;
  margin: 0;
  padding: 0;
  list-style: none;
}
.overview__meta {
  display: block;
  font-size: 13px;
  color: var(--av-muted);
}
.overview__help {
  margin: 0.75rem 0 0;
  font-size: 14px;
  color: var(--av-muted);
}
</style>
