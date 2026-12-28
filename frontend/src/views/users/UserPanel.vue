<script setup lang="ts">
import { computed, ref } from 'vue';
import {
  inviteUser,
  resendInvite,
  resetTwoFactor,
  ROLE_OPTIONS,
  setBlocked,
  updateUser,
  type ManagedUser,
  type UserInput,
} from '@/api/users';
import {
  ActionBar,
  AppButton,
  ConfirmDialog,
  EmailInput,
  NoticeMessage,
  SelectInput,
  showToast,
  SidePanel,
  StatusBadge,
  TextInput,
} from '@/components';
import { useSubmit } from '@/composables/useSubmit';
import UserEmailSection from './UserEmailSection.vue';
import UserGuideField from './UserGuideField.vue';

// Side panel of Gebruikers: invite a new user (user = null) or change name and role, block, unblock and send a new
// invitation. Changing the login address is a section of its own.
const { user } = defineProps<{ user: ManagedUser | null }>();
const emit = defineEmits<{ saved: [user: ManagedUser]; close: [] }>();

const form = ref<UserInput>({
  name: user?.name ?? '',
  email: user?.email ?? '',
  role: user?.role ?? '',
  ...(user === null ? {} : { guide: user.guide_id ?? '' }),
});
const confirmBlock = ref(false);
const confirmReset = ref(false);

/** Says that the invitation went out, or that it did not because there is no mail server yet. */
function reportInvite(result: ManagedUser, sent: string): void {
  if (result.mail_sent === false) {
    showToast(
      'Er is geen uitnodiging verstuurd: stel eerst de mailserver in (Instellingen > E-mail) en kies daarna Nieuwe uitnodiging.',
      'error',
    );
  } else {
    showToast(sent);
  }
}

const save = useSubmit(async () => {
  const result = user === null ? await inviteUser(form.value) : await updateUser(user.id, form.value);
  if (user === null) reportInvite(result, `Uitnodiging verstuurd naar ${result.email}`);
  else showToast('Gebruiker opgeslagen');
  emit('saved', result);
});

const block = useSubmit(async () => {
  if (user === null) return;
  confirmBlock.value = false;
  const result = await setBlocked(user.id, !user.blocked);
  showToast(result.blocked ? 'Gebruiker geblokkeerd' : 'Blokkade opgeheven');
  emit('saved', result);
});

const invite = useSubmit(async () => {
  if (user === null) return;
  reportInvite(await resendInvite(user.id), `Nieuwe uitnodiging verstuurd naar ${user.email}`);
});

const reset = useSubmit(async () => {
  if (user === null) return;
  confirmReset.value = false;
  const result = await resetTwoFactor(user.id);
  showToast('Tweestapsverificatie uitgezet');
  emit('saved', result);
});

const error = computed(() => save.error.value ?? block.error.value ?? invite.error.value ?? reset.error.value);
const roleError = computed(() => save.fieldError('role'));
const blockError = computed(() => block.fieldError('user'));
</script>

<template>
  <SidePanel
    :title="user === null ? 'Gebruiker uitnodigen' : user.name"
    :subtitle="user === null ? 'De gebruiker krijgt een e-mail om een wachtwoord te kiezen.' : user.email"
    back-label="Terug naar Gebruikers"
    @close="emit('close')"
  >
    <template v-if="user" #badge>
      <StatusBadge :tone="user.blocked ? 'danger' : 'success'">{{
        user.blocked ? 'Geblokkeerd' : 'Actief'
      }}</StatusBadge>
    </template>
    <div class="user-form">
      <NoticeMessage v-if="error && !roleError && !blockError" tone="error">{{ error }}</NoticeMessage>
      <NoticeMessage v-if="blockError" tone="error">{{ blockError }}</NoticeMessage>
      <TextInput v-model="form.name" label="Naam" required autocomplete="off" :error="save.fieldError('name')" />
      <EmailInput v-if="user === null" v-model="form.email" required :error="save.fieldError('email')" />
      <SelectInput
        v-model="form.role"
        label="Rol"
        placeholder="Geen rol (geen rechten)"
        :options="ROLE_OPTIONS"
        help="De rol bepaalt de rechten, net als in het huidige CRM."
        :error="roleError"
      />
      <UserGuideField
        v-if="user !== null && form.role === 'reisleider'"
        :model-value="form.guide ?? ''"
        :error="save.fieldError('guide_id')"
        @update:model-value="form.guide = $event"
      />
      <UserEmailSection v-if="user !== null" :user="user" @saved="emit('saved', $event)" />
      <div v-if="user?.invite_pending && !user.blocked" class="user-form__invite">
        <p>
          Nog niet ingelogd of de uitnodiging verlopen? Stuur een nieuwe uitnodiging; de vorige link werkt dan niet
          meer.
        </p>
        <AppButton variant="outline" :busy="invite.busy.value" @click="invite.submit">Nieuwe uitnodiging</AppButton>
      </div>
      <div v-if="user?.two_factor_enabled" class="user-form__invite">
        <p>
          Tweestapsverificatie staat aan. Kan deze gebruiker niet meer bij de authenticator-app (toestel kwijt), zet het
          dan uit; daarna stelt de gebruiker het opnieuw in onder Mijn account.
        </p>
        <AppButton variant="outline" :busy="reset.busy.value" @click="confirmReset = true"
          >Tweestapsverificatie uitzetten</AppButton
        >
      </div>
    </div>
    <template #actions>
      <ActionBar>
        <template v-if="user" #start>
          <AppButton
            :variant="user.blocked ? 'secondary' : 'danger'"
            :busy="block.busy.value"
            @click="user.blocked ? block.submit() : (confirmBlock = true)"
            >{{ user.blocked ? 'Deblokkeren' : 'Blokkeren' }}</AppButton
          >
        </template>
        <AppButton variant="secondary" @click="emit('close')">Annuleren</AppButton>
        <AppButton :busy="save.busy.value" @click="save.submit">{{
          user === null ? 'Uitnodigen' : 'Opslaan'
        }}</AppButton>
      </ActionBar>
    </template>
    <ConfirmDialog
      v-if="user"
      :open="confirmBlock"
      title="Gebruiker blokkeren?"
      confirm-label="Blokkeren"
      danger
      @confirm="block.submit"
      @cancel="confirmBlock = false"
    >
      {{ user.name }} wordt direct uitgelogd en kan niet meer inloggen tot je de blokkade opheft.
    </ConfirmDialog>
    <ConfirmDialog
      v-if="user"
      :open="confirmReset"
      title="Tweestapsverificatie uitzetten?"
      confirm-label="Uitzetten"
      danger
      @confirm="reset.submit"
      @cancel="confirmReset = false"
    >
      {{ user.name }} logt daarna in met alleen het wachtwoord en krijgt hierover een e-mail.
    </ConfirmDialog>
  </SidePanel>
</template>

<style scoped>
.user-form {
  display: grid;
  gap: 1rem;
}
.user-form__invite {
  display: grid;
  justify-items: start;
  gap: 0.5rem;
  padding-top: 1rem;
  border-top: 1px solid var(--av-line);
}
.user-form__invite p {
  margin: 0;
  font-size: 14px;
  color: var(--av-muted);
}
</style>
