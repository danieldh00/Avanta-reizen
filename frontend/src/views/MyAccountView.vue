<script setup lang="ts">
import { reactive, ref } from 'vue';
import { useRouter } from 'vue-router';
import { changePassword, logoutEverywhere, updateAccountName } from '@/api/account';
import { AppButton, ConfirmDialog, NoticeMessage, PageHeader, showToast, TextInput } from '@/components';
import { useSubmit } from '@/composables/useSubmit';
import { LOGIN_ROUTE } from '@/router/guard';
import { clearSession, renameSessionUser, useSession } from '@/session';
import TwoFactorSection from './TwoFactorSection.vue';

// /app/account (Mijn account): the user's own name, a new password (needs the current one), two-factor
// authentication and logging out on every device. E-mail address and role are shown only; an administrator changes them.
const router = useRouter();
const { user } = useSession();

const name = ref(user.value?.name ?? '');
const saveName = useSubmit(async () => {
  const stored = await updateAccountName(name.value);
  name.value = stored;
  renameSessionUser(stored);
  showToast('Naam opgeslagen');
});

const passwords = reactive({ current: '', password: '', confirmation: '' });
const savePassword = useSubmit(async () => {
  try {
    showToast(await changePassword({ ...passwords }));
  } finally {
    passwords.current = '';
    passwords.password = '';
    passwords.confirmation = '';
  }
});

const confirmLogout = ref(false);
const signOutEverywhere = useSubmit(async () => {
  confirmLogout.value = false;
  await logoutEverywhere();
  clearSession();
  await router.push({ name: LOGIN_ROUTE });
});
</script>

<template>
  <div class="my-account">
    <PageHeader title="Mijn account" />

    <section class="my-account__section" aria-labelledby="my-account-details">
      <h2 id="my-account-details">Gegevens</h2>
      <form class="my-account__form" novalidate @submit.prevent="saveName.submit">
        <NoticeMessage v-if="saveName.error.value && !saveName.fieldError('name')" tone="error">
          {{ saveName.error.value }}
        </NoticeMessage>
        <TextInput v-model="name" label="Naam" autocomplete="name" required :error="saveName.fieldError('name')" />
        <dl class="my-account__facts">
          <dt>E-mailadres</dt>
          <dd>{{ user?.email }}</dd>
          <dt>Rol</dt>
          <dd>{{ user?.role_label ?? 'Geen rol' }}</dd>
        </dl>
        <p class="my-account__help">Een ander e-mailadres of een andere rol regelt de beheerder.</p>
        <div><AppButton type="submit" :busy="saveName.busy.value">Opslaan</AppButton></div>
      </form>
    </section>

    <div class="my-account__section"><TwoFactorSection /></div>

    <section class="my-account__section" aria-labelledby="my-account-password">
      <h2 id="my-account-password">Wachtwoord wijzigen</h2>
      <form class="my-account__form" novalidate @submit.prevent="savePassword.submit">
        <NoticeMessage
          v-if="
            savePassword.error.value &&
            !savePassword.fieldError('current_password') &&
            !savePassword.fieldError('password')
          "
          tone="error"
        >
          {{ savePassword.error.value }}
        </NoticeMessage>
        <TextInput
          v-model="passwords.current"
          label="Huidig wachtwoord"
          type="password"
          autocomplete="current-password"
          required
          :error="savePassword.fieldError('current_password')"
        />
        <TextInput
          v-model="passwords.password"
          label="Nieuw wachtwoord"
          type="password"
          autocomplete="new-password"
          help="Minimaal 12 tekens; een lange zin is sterk en goed te onthouden."
          required
          :error="savePassword.fieldError('password')"
        />
        <TextInput
          v-model="passwords.confirmation"
          label="Herhaal het nieuwe wachtwoord"
          type="password"
          autocomplete="new-password"
          required
        />
        <p class="my-account__help">Je blijft hier ingelogd; op je andere apparaten word je uitgelogd.</p>
        <div><AppButton type="submit" :busy="savePassword.busy.value">Wachtwoord wijzigen</AppButton></div>
      </form>
    </section>

    <section class="my-account__section" aria-labelledby="my-account-sessions">
      <h2 id="my-account-sessions">Overal uitloggen</h2>
      <p>Ben je ergens ingelogd gebleven, bijvoorbeeld op een apparaat dat je kwijt bent? Log dan overal uit.</p>
      <NoticeMessage v-if="signOutEverywhere.error.value" tone="error">{{
        signOutEverywhere.error.value
      }}</NoticeMessage>
      <div>
        <AppButton variant="danger" :busy="signOutEverywhere.busy.value" @click="confirmLogout = true">
          Overal uitloggen
        </AppButton>
      </div>
    </section>

    <ConfirmDialog
      :open="confirmLogout"
      title="Overal uitloggen?"
      confirm-label="Overal uitloggen"
      danger
      @confirm="signOutEverywhere.submit"
      @cancel="confirmLogout = false"
    >
      Je wordt op al je apparaten uitgelogd, ook hier. Daarna log je opnieuw in.
    </ConfirmDialog>
  </div>
</template>

<style scoped>
.my-account {
  display: grid;
  gap: 1.5rem;
  max-width: 40rem;
}
.my-account__section {
  display: grid;
  gap: 0.75rem;
  padding: 1.5rem;
  border: 1px solid var(--av-line);
  border-radius: var(--av-radius-large);
  background: var(--av-surface);
}
.my-account__section h2 {
  margin: 0;
  font-size: 1.125rem;
}
.my-account__section p {
  margin: 0;
}
.my-account__form {
  display: grid;
  gap: 1rem;
}
.my-account__facts {
  display: grid;
  grid-template-columns: max-content 1fr;
  gap: 0.25rem 1rem;
  margin: 0;
}
.my-account__facts dd {
  margin: 0;
  overflow-wrap: anywhere;
}
.my-account__help {
  color: var(--av-muted);
}
</style>
