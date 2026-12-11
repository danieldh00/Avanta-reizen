<script setup lang="ts">
import { PageHeader } from '@/components';
import { useSession } from '@/session';

// Start screen of the CRM until the overview with figures exists (phase 3): greets the user.
const { user } = useSession();
</script>

<template>
  <PageHeader title="Overzicht" :subtitle="user ? `Welkom, ${user.name}.` : undefined" />
</template>
