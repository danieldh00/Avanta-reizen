<script setup lang="ts">
import { AppButton, ModalDialog } from '@/components';
import { answerLogin, loginQuestion } from '@/relogin';
import { refreshSession } from '@/session';
import LoginSteps from './LoginSteps.vue';

// The session ended while there is work on the screen: log in again on top of it, as the same user, and the waiting
// request goes on. "Later" leaves the screen as it is, for example to copy a text first.
const { email } = defineProps<{ email: string }>();

async function loggedIn(): Promise<void> {
  await refreshSession();
  answerLogin(true);
}
</script>

<template>
  <ModalDialog :open="loginQuestion" title="Je sessie is verlopen" @cancel="answerLogin(false)">
    <p class="session-dialog__text">
      Log opnieuw in als {{ email }}. Wat je hebt getypt blijft staan en wordt daarna alsnog verwerkt.
    </p>
    <LoginSteps v-if="loginQuestion" :email="email" :done="loggedIn" />
    <p class="session-dialog__later"><AppButton variant="outline" @click="answerLogin(false)">Later</AppButton></p>
  </ModalDialog>
</template>

<style scoped>
.session-dialog__text {
  margin: 0.75rem 0 1rem;
  overflow-wrap: anywhere;
}
.session-dialog__later {
  margin: 1rem 0 0;
  text-align: center;
}
</style>
