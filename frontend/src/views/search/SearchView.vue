<script setup lang="ts">
import { ref, watch } from 'vue';
import { RouterLink, useRoute } from 'vue-router';
import { searchCrm, type SearchResult } from '@/api/search';
import { ErrorState, LoadingState, PageContainer, PageHeader } from '@/components';

// Results of the search over the CRM: per source a heading with the first hits. The server only searches the sources
// the user may see, so an empty answer for a user without any source says so.
const route = useRoute();
const result = ref<SearchResult | null>(null);
const loadError = ref<unknown>(null);
const MIN_LENGTH = 2;
// Counts searches: an answer that arrives after a newer search is ignored.
let ticket = 0;

async function load(): Promise<void> {
  const current = ++ticket;
  loadError.value = null;
  result.value = null;
  const term = typeof route.query.q === 'string' ? route.query.q.trim() : '';
  try {
    const found = await searchCrm(term);
    if (current === ticket) result.value = found;
  } catch (caught) {
    if (current === ticket) loadError.value = caught;
  }
}

watch(() => route.query.q, load, { immediate: true });
</script>

<template>
  <PageContainer>
    <PageHeader :title="result?.q ? `Zoeken: ${result.q}` : 'Zoeken'" />
    <ErrorState v-if="loadError" :error="loadError" @retry="load" />
    <LoadingState v-else-if="!result" />
    <div v-else class="search">
      <p v-if="!result.searchable">Er is niets dat je kunt doorzoeken.</p>
      <p v-else-if="result.too_short">Typ minstens {{ MIN_LENGTH }} tekens.</p>
      <p v-else-if="!result.q">Zoek op naam, e-mailadres, referentie, reiscode of titel.</p>
      <p v-else-if="result.groups.length === 0">Niets gevonden voor “{{ result.q }}”.</p>
      <section
        v-for="group in result.groups"
        :key="group.key"
        :aria-labelledby="`search-${group.key}`"
        class="search__group"
      >
        <h2 :id="`search-${group.key}`">{{ group.title }}</h2>
        <ul>
          <li v-for="hit in group.items" :key="hit.id">
            <RouterLink :to="hit.href">{{ hit.label }}</RouterLink>
            <span v-if="hit.detail" class="search__detail">{{ hit.detail }}</span>
          </li>
        </ul>
        <p v-if="group.more" class="search__more">
          Alleen de eerste {{ group.items.length }}; maak de zoekterm specifieker.
        </p>
      </section>
    </div>
  </PageContainer>
</template>

<style scoped>
.search {
  display: grid;
  gap: 1rem;
}
.search__group h2 {
  margin: 0 0 0.4rem;
  font-size: 1.1rem;
}
.search__group ul {
  display: grid;
  gap: 0.4rem;
  margin: 0;
  padding: 0;
  list-style: none;
}
.search__detail {
  display: block;
  font-size: 13px;
  color: var(--av-muted);
}
.search__more {
  margin: 0.4rem 0 0;
  font-size: 13px;
  color: var(--av-muted);
}
</style>
