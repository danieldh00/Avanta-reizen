<script setup lang="ts">
import { ref } from 'vue';
import { erasePerson, inspectionUrl, type Person } from '@/api/persons';
import { AppButton, CheckboxInput, ExportButton, NoticeMessage, showToast, TextInput } from '@/components';
import { useSubmit } from '@/composables/useSubmit';

// Tab "AVG" (right avg): the inspection export as Excel, and erasing the person. Erasing cannot be undone: the user
// types WISSEN, and with a booking for a trip that has not ended also ticks that office can no longer reach them.
const { person } = defineProps<{ person: Person }>();
const emit = defineEmits<{ changed: [person: Person] }>();

const confirmation = ref('');
const ongoing = ref(false);

const erase = useSubmit(async () => {
  const result = await erasePerson(person.id, { confirmation: confirmation.value, ongoing: ongoing.value });
  showToast('De deelnemer is gewist');
  emit('changed', result);
});
</script>

<template>
  <div class="person-privacy">
    <section class="privacy-section" aria-labelledby="privacy-inspection">
      <h3 id="privacy-inspection" class="privacy-heading">Inzage</h3>
      <p class="privacy-text">
        Alle gegevens van deze persoon als Excel-bestand, om aan de persoon te sturen. Bijzondere gegevens alleen waarop
        je recht hebt. De export komt in het auditlog.
      </p>
      <div><ExportButton :href="inspectionUrl(person.id)" label="Gegevens exporteren (.xlsx)" /></div>
    </section>
    <section class="privacy-section" aria-labelledby="privacy-erase">
      <h3 id="privacy-erase" class="privacy-heading">Persoon wissen</h3>
      <p v-if="person.anonymized_at" class="privacy-text">Deze persoon is gewist.</p>
      <form v-else class="privacy-section" @submit.prevent="erase.submit">
        <p class="privacy-text">
          Wist naam, adres, contact en bijzondere gegevens. De toestemmingen blijven als bewijs, zonder
          persoonsgegevens. Niet terug te draaien.
        </p>
        <NoticeMessage v-if="erase.error.value" tone="error">{{ erase.error.value }}</NoticeMessage>
        <TextInput
          v-model="confirmation"
          label="Typ WISSEN ter bevestiging"
          autocomplete="off"
          :maxlength="20"
          required
          :error="erase.fieldError('confirmation')"
        />
        <CheckboxInput
          v-if="erase.fieldError('ongoing') || ongoing"
          v-model="ongoing"
          label="Ook wissen als er nog een lopende of toekomstige reis is (kantoor kan de reiziger dan niet meer bereiken)"
          :error="erase.fieldError('ongoing')"
        />
        <div><AppButton type="submit" variant="danger" :busy="erase.busy.value">Persoon wissen</AppButton></div>
      </form>
    </section>
  </div>
</template>

<style scoped>
.person-privacy,
.privacy-section {
  display: grid;
  gap: 0.75rem;
}
.person-privacy {
  gap: 1.5rem;
}
.privacy-heading,
.privacy-text {
  margin: 0;
}
.privacy-heading {
  font-size: 16px;
  color: var(--av-ink);
}
.privacy-text {
  color: var(--av-muted);
}
</style>
