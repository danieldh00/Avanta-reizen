<script setup lang="ts">
import { RouterView, useRouter } from 'vue-router';
import { ErrorState, ToastHost } from '@/components';
import { failedNavigation, retryNavigation } from '@/router/navigation-failure';

// Messages (ToastHost) belong to every screen: the CRM, the traveller account, the payment page and logging in.
const router = useRouter();
</script>

<template>
  <main v-if="failedNavigation">
    <ErrorState :error="failedNavigation.error" @retry="retryNavigation(router)" />
  </main>
  <RouterView v-else />
  <ToastHost />
</template>
