<script setup lang="ts">
import { ref } from 'vue';
import { addBookingNote, type Booking } from '@/api/bookings';
import { AppButton, formatDateTime, NoticeMessage, showToast, TextArea } from '@/components';
import { useSubmit } from '@/composables/useSubmit';
import { STATUS_LABEL } from './status';

// The history of a booking, newest first: status changes and notes with who and when. With the right to change
// bookings a note can be added; it is kept with the booking (not in the audit log).
const { booking } = defineProps<{ booking: Booking }>();
const emit = defineEmits<{ changed: [booking: Booking] }>();

const NOTE_MAX = 1000;
const note = ref('');

const describe = (event: Booking['events'][number]) => {
  if (event.from_status === null) return 'Aangemeld';
  if (event.from_status === event.to_status) return 'Notitie';
  return event.to_status === null ? 'Status gewijzigd' : `Status: ${STATUS_LABEL[event.to_status]}`;
};

const save = useSubmit(async () => {
  const result = await addBookingNote(booking.id, note.value);
  note.value = '';
  showToast('Notitie toegevoegd');
  emit('changed', result);
});
</script>

<template>
  <div class="booking-history">
    <form v-if="booking.can_edit" class="booking-note" aria-label="Notitie toevoegen" @submit.prevent="save.submit">
      <NoticeMessage v-if="save.error.value" tone="error">{{ save.error.value }}</NoticeMessage>
      <TextArea
        v-model="note"
        label="Notitie"
        required
        :rows="2"
        :maxlength="NOTE_MAX"
        :error="save.fieldError('note')"
      />
      <div class="booking-note__actions">
        <AppButton type="submit" :disabled="note.trim() === ''" :busy="save.busy.value">Notitie toevoegen</AppButton>
      </div>
    </form>
    <ol class="booking-events" aria-label="Historie">
      <li v-for="event in [...booking.events].reverse()" :key="event.id" class="booking-event">
        <strong class="booking-event__title">{{ describe(event) }}</strong>
        <span class="booking-event__meta"
          >{{ formatDateTime(event.created_at)
          }}<template v-if="event.actor_name"> · {{ event.actor_name }}</template></span
        >
        <p v-if="event.note" class="booking-event__note">{{ event.note }}</p>
      </li>
    </ol>
  </div>
</template>

<style scoped>
.booking-history {
  display: grid;
  gap: 1.25rem;
}
.booking-note {
  display: grid;
  gap: 0.75rem;
}
.booking-note__actions {
  display: flex;
  justify-content: flex-end;
}
.booking-events {
  display: grid;
  gap: 0.75rem;
  margin: 0;
  padding: 0;
  list-style: none;
}
.booking-event {
  padding: 0.6rem 0.75rem;
  border: 1px solid var(--av-line);
  border-radius: 6px;
}
.booking-event__title,
.booking-event__meta {
  display: block;
}
.booking-event__meta {
  font-size: 13px;
  color: var(--av-muted);
}
.booking-event__note {
  margin: 0.35rem 0 0;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}
</style>
