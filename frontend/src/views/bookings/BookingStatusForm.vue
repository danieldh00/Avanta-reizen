<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { RouterLink } from 'vue-router';
import { changeBookingStatus, type Booking } from '@/api/bookings';
import { AppButton, NoticeMessage, SelectInput, showToast, TextArea } from '@/components';
import { useSubmit } from '@/composables/useSubmit';
import { can } from '@/permissions';
import { useSession } from '@/session';

// Change the status of a booking to one of the next statuses the server offers. The status the user saw goes along,
// so the server refuses (409) when someone else changed it meanwhile. Cancelling needs a reason.
const { booking } = defineProps<{ booking: Booking }>();
const emit = defineEmits<{ changed: [booking: Booking] }>();

const NOTE_MAX = 1000;
const target = ref('');
const note = ref('');

const options = computed(() => booking.next_statuses.map((status) => ({ value: status.value, label: status.label })));
const { user } = useSession();
const canPay = computed(() => can(user.value, 'betalingen'));
const settingPaid = computed(() => target.value === 'aanbetaald' || target.value === 'betaald');
const cancelling = computed(() => target.value === 'geannuleerd');

watch(
  () => booking.status,
  () => {
    target.value = '';
    note.value = '';
  },
);

const change = useSubmit(async () => {
  const next = booking.next_statuses.find((status) => status.value === target.value);
  if (next === undefined) return;
  const result = await changeBookingStatus(booking.id, { from: booking.status, to: next.value, note: note.value });
  showToast(`Status gewijzigd naar ${next.label}`);
  emit('changed', result);
});
</script>

<template>
  <form class="booking-status" aria-label="Status wijzigen" @submit.prevent="change.submit">
    <NoticeMessage v-if="change.error.value" tone="error">{{ change.error.value }}</NoticeMessage>
    <SelectInput
      v-model="target"
      label="Nieuwe status"
      placeholder="Kies een status"
      :options="options"
      :error="change.fieldError('to')"
    />
    <NoticeMessage v-if="settingPaid" tone="warning">
      Zonder geregistreerde betaling blijft het bedrag openstaan. Registreer liever de betaling<template v-if="canPay">
        bij <RouterLink :to="`/app/betalingen/${booking.id}`">Betalingen</RouterLink></template
      >; de status gaat dan vanzelf mee.
    </NoticeMessage>
    <TextArea
      v-if="target !== ''"
      v-model="note"
      :label="cancelling ? 'Reden van annuleren' : 'Toelichting (optioneel)'"
      :required="cancelling"
      :rows="2"
      :maxlength="NOTE_MAX"
      :error="change.fieldError('note')"
    />
    <div class="booking-status__actions">
      <AppButton type="submit" :disabled="target === ''" :busy="change.busy.value">Status wijzigen</AppButton>
    </div>
  </form>
</template>

<style scoped>
.booking-status {
  display: grid;
  gap: 0.75rem;
  padding-bottom: 1.25rem;
  border-bottom: 1px solid var(--av-line);
}
.booking-status__actions {
  display: flex;
  justify-content: flex-end;
}
</style>
