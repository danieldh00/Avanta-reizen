<script setup lang="ts">
import { ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import AppIcon from './AppIcon.vue';

// The search field in the header bar: Enter opens the results page (/app/zoeken?q=...), which holds the real search.
const route = useRoute();
const router = useRouter();
const term = ref(typeof route.query.q === 'string' ? route.query.q : '');

watch(
  () => route.query.q,
  (value) => {
    if (route.path === '/app/zoeken') term.value = typeof value === 'string' ? value : '';
  },
);

async function submit(): Promise<void> {
  const text = term.value.trim();
  await router.push({ path: '/app/zoeken', query: text === '' ? {} : { q: text } });
}
</script>

<template>
  <form class="search-field" role="search" @submit.prevent="submit">
    <label class="visually-hidden" for="crm-search">Zoeken in het CRM</label>
    <AppIcon name="search" />
    <input
      id="crm-search"
      v-model="term"
      class="search-field__input"
      type="text"
      enterkeyhint="search"
      placeholder="Zoeken"
      maxlength="100"
    />
  </form>
</template>

<style scoped>
.search-field {
  display: flex;
  align-items: center;
  gap: 0.4rem;
  flex: 0 1 16rem;
  min-width: 0;
  margin-left: auto;
  padding: 0 0.6rem;
  border-radius: var(--av-radius);
  box-shadow: inset 0 0 0 1px var(--av-line-strong);
  background: var(--av-surface);
}
.search-field__input {
  flex: 1;
  min-width: 0;
  min-height: 38px;
  border: 0;
  background: transparent;
  font: inherit;
  color: var(--av-ink);
}
.search-field__input:focus {
  outline: none;
}
.search-field:focus-within {
  box-shadow: inset 0 0 0 2px var(--av-accent);
}
</style>
