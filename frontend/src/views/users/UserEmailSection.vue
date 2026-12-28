<script setup lang="ts">
import { ref } from 'vue';
import { changeUserEmail, type ManagedUser } from '@/api/users';
import { AppButton, EmailInput, NoticeMessage, showToast } from '@/components';
import { useSubmit } from '@/composables/useSubmit';

// Another login address for an existing user, apart from the form of name and role: it ends every session of the user.
const { user } = defineProps<{ user: ManagedUser }>();
const emit = defineEmits<{ saved: [user: ManagedUser] }>();

const editing = ref(false);
const email = ref('');

function start(): void {
  email.value = user.email;
  editing.value = true;
}

const save = useSubmit(async () => {
  const changed = await changeUserEmail(user.id, email.value);
  showToast(
    changed.invite_pending && !user.blocked ? `Uitnodiging verstuurd naar ${changed.email}` : 'E-mailadres gewijzigd',
  );
  editing.value = false;
  emit('saved', { ...user, ...changed });
});
</script>

<template>
  <div class="user-email">
    <template v-if="editing">
      <NoticeMessage v-if="save.error.value && !save.fieldError('email')" tone="error">{{
        save.error.value
      }}</NoticeMessage>
      <EmailInput v-model="email" label="Nieuw e-mailadres" required :error="save.fieldError('email')" />
      <p v-if="user.invite_pending && user.blocked">
        De oude uitnodiging vervalt. Zolang de gebruiker geblokkeerd is, gaat er geen nieuwe weg: verstuur die na het
        deblokkeren met de knop Nieuwe uitnodiging.
      </p>
      <p v-else-if="user.invite_pending">De gebruiker krijgt op het nieuwe adres een nieuwe uitnodiging.</p>
      <p v-else>
        De gebruiker wordt overal uitgelogd en logt daarna in met het nieuwe adres. Het oude adres krijgt een melding.
      </p>
      <div class="user-email__buttons">
        <AppButton variant="secondary" @click="editing = false">Niet wijzigen</AppButton>
        <AppButton :busy="save.busy.value" @click="save.submit">E-mailadres opslaan</AppButton>
      </div>
    </template>
    <template v-else>
      <p>Inloggen met {{ user.email }}.</p>
      <AppButton variant="outline" @click="start">E-mailadres wijzigen</AppButton>
    </template>
  </div>
</template>

<style scoped>
.user-email {
  display: grid;
  justify-items: start;
  gap: 0.5rem;
  padding-top: 1rem;
  border-top: 1px solid var(--av-line);
}
.user-email p {
  margin: 0;
  font-size: 14px;
  color: var(--av-muted);
  overflow-wrap: anywhere;
}
.user-email__buttons {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
}
</style>
