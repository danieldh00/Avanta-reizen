<script setup lang="ts">
import { ref } from 'vue';
import { CONSENT_VIA, withdrawConsent, type Consent, type Person } from '@/api/persons';
import { AppButton, ConfirmDialog, formatDateTime, NoticeMessage, showToast, StatusBadge } from '@/components';
import { useSubmit } from '@/composables/useSubmit';
import PersonConsentForm from './PersonConsentForm.vue';

// The consents of a person with the text version. An art. 9 consent can be withdrawn here; that wipes the block it
// covers, so it asks for confirmation first. The terms and the parent's consent belong to the booking.
const { person } = defineProps<{ person: Person }>();
const emit = defineEmits<{ changed: [person: Person] }>();

const GIVEN_BY: Record<string, string> = { deelnemer: 'Deelnemer', ouder_voogd: 'Ouder of voogd' };

/** Where the consent comes from: the text version of the form, or how it reached office. */
function origin(consent: Consent): string {
  if (consent.given_via === '') return `tekstversie ${consent.text_version}`;
  const via = CONSENT_VIA.find((option) => option.value === consent.given_via)?.label ?? consent.given_via;
  return `${via.toLowerCase()}, vastgelegd door kantoor`;
}

const pending = ref<Consent | null>(null);

const withdraw = useSubmit(async () => {
  const consent = pending.value;
  if (consent === null) return;
  pending.value = null;
  const result = await withdrawConsent(person.id, consent.id);
  showToast('Toestemming ingetrokken; de gegevens zijn gewist');
  emit('changed', result);
});
</script>

<template>
  <div class="person-consents">
    <NoticeMessage v-if="withdraw.error.value" tone="error">{{ withdraw.error.value }}</NoticeMessage>
    <p v-if="person.consents.length === 0" class="consent-empty">Geen toestemmingen vastgelegd.</p>
    <ul v-else class="consent-list" aria-label="Toestemmingen">
      <li v-for="consent in person.consents" :key="consent.id" class="consent-item">
        <div class="consent-item__text">
          <strong class="consent-label">{{ consent.label }}</strong>
          <span class="consent-sub"
            >{{ GIVEN_BY[consent.given_by] ?? consent.given_by }} · gegeven {{ formatDateTime(consent.given_at) }} ·
            {{ origin(consent) }}</span
          >
        </div>
        <StatusBadge :tone="consent.withdrawn_at ? 'cancelled' : 'success'">{{
          consent.withdrawn_at ? `Ingetrokken ${formatDateTime(consent.withdrawn_at)}` : 'Geldig'
        }}</StatusBadge>
        <AppButton v-if="consent.withdrawable" variant="outline" :busy="withdraw.busy.value" @click="pending = consent"
          >Intrekken</AppButton
        >
      </li>
    </ul>
    <PersonConsentForm :person="person" @saved="emit('changed', $event)" />
    <ConfirmDialog
      :open="pending !== null"
      title="Toestemming intrekken?"
      confirm-label="Intrekken en wissen"
      danger
      @confirm="withdraw.submit"
      @cancel="pending = null"
    >
      De toestemming eindigt en de gegevens die erbij horen worden direct gewist. Dit kan niet ongedaan worden gemaakt.
    </ConfirmDialog>
  </div>
</template>

<style scoped>
.person-consents {
  display: grid;
  gap: 1rem;
}
.consent-label,
.consent-sub {
  display: block;
}
.consent-label {
  color: var(--av-ink);
  font-weight: 600;
}
.consent-sub {
  font-size: 13px;
  color: var(--av-muted);
}
.consent-list {
  display: grid;
  gap: 0.5rem;
  margin: 0;
  padding: 0;
  list-style: none;
}
.consent-item {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.5rem 0.75rem;
  padding: 0.75rem 1rem;
  border: 1px solid var(--av-line);
  border-radius: var(--av-radius-large);
}
.consent-item__text {
  flex: 1 1 16rem;
  min-width: 0;
}
.consent-empty {
  margin: 0;
  color: var(--av-muted);
}
</style>
