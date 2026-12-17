<script setup lang="ts" generic="Row">
import { computed } from 'vue';
import EmptyState from './EmptyState.vue';
import ErrorState from './ErrorState.vue';
import LoadingState from './LoadingState.vue';
import type { DataColumn, DataSort } from './types';

// Every list of the CRM: a table from 720px, cards below that. Handles loading, error and empty states, sorting,
// the selected row and the column priority for the shared screen (layout B). Clicking a row emits `select`; the first
// cell holds a real button so the keyboard can open a row too. A `readonly` list (an overview without details) has no
// buttons and emits nothing; its cards show every column.
const {
  columns,
  rows,
  rowKey,
  selectedKey,
  sort,
  compact,
  readonly,
  error = null,
  emptyText = 'Niets gevonden',
} = defineProps<{
  columns: readonly DataColumn<Row>[];
  rows: readonly Row[];
  rowKey: (row: Row) => string;
  caption: string;
  selectedKey?: string | null | undefined;
  sort?: DataSort | undefined;
  loading?: boolean;
  error?: unknown;
  compact?: boolean;
  readonly?: boolean;
  emptyText?: string;
}>();

const emit = defineEmits<{ select: [row: Row]; sort: [sort: DataSort]; retry: [] }>();

defineSlots<
  Record<`cell-${string}`, (props: { row: Row }) => unknown> & {
    card?: (props: { row: Row }) => unknown;
    summary?: () => unknown;
    footer?: () => unknown;
    empty?: () => unknown;
  }
>();

const shownColumns = computed(() => (compact ? columns.filter((column) => column.priority !== 'low') : columns));

function ariaSort(column: DataColumn<Row>): 'ascending' | 'descending' | undefined {
  if (sort?.key !== column.key) return undefined;
  return sort.direction === 'asc' ? 'ascending' : 'descending';
}

function toggleSort(column: DataColumn<Row>): void {
  const direction = sort?.key === column.key && sort.direction === 'asc' ? 'desc' : 'asc';
  emit('sort', { key: column.key, direction });
}

const text = (column: DataColumn<Row>, row: Row): string => String(column.value?.(row) ?? '');
</script>

<template>
  <div class="data-list">
    <div v-if="$slots.summary" class="data-list__summary"><slot name="summary" /></div>
    <LoadingState v-if="loading" />
    <ErrorState v-else-if="error" :error="error" @retry="emit('retry')" />
    <template v-else-if="rows.length === 0">
      <slot name="empty"><EmptyState :title="emptyText" /></slot>
    </template>
    <template v-else>
      <div class="data-list__scroll">
        <table class="data-list__table">
          <caption class="visually-hidden">
            {{
              caption
            }}
          </caption>
          <thead>
            <tr>
              <th
                v-for="column in shownColumns"
                :key="column.key"
                scope="col"
                :class="{ 'data-list__end': column.align === 'end', 'data-list__wrap': column.wrap }"
                :aria-sort="ariaSort(column)"
              >
                <button v-if="column.sortable" class="data-list__sort" type="button" @click="toggleSort(column)">
                  {{ column.label }}
                  <span aria-hidden="true">{{
                    ariaSort(column) === 'ascending' ? '↑' : ariaSort(column) === 'descending' ? '↓' : ''
                  }}</span>
                </button>
                <template v-else>{{ column.label }}</template>
              </th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="row in rows"
              :key="rowKey(row)"
              :aria-current="rowKey(row) === selectedKey ? 'true' : undefined"
              :class="{ 'data-list__row--static': readonly }"
              @click="readonly || emit('select', row)"
            >
              <td
                v-for="(column, index) in shownColumns"
                :key="column.key"
                :class="{ 'data-list__end': column.align === 'end', 'data-list__wrap': column.wrap }"
              >
                <button
                  v-if="index === 0 && !readonly"
                  class="data-list__open"
                  type="button"
                  @click.stop="emit('select', row)"
                >
                  <slot :name="`cell-${column.key}`" :row="row">{{ text(column, row) }}</slot>
                </button>
                <slot v-else :name="`cell-${column.key}`" :row="row">{{ text(column, row) }}</slot>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <ul class="data-list__cards">
        <li v-for="row in rows" :key="rowKey(row)" :aria-current="rowKey(row) === selectedKey ? 'true' : undefined">
          <div v-if="readonly" class="data-list__card data-list__card--static">
            <slot name="card" :row="row">
              <dl class="data-list__fields">
                <template v-for="column in columns" :key="column.key">
                  <dt>{{ column.label }}</dt>
                  <dd>
                    <slot :name="`cell-${column.key}`" :row="row">{{ text(column, row) }}</slot>
                  </dd>
                </template>
              </dl>
            </slot>
          </div>
          <button v-else class="data-list__card" type="button" @click="emit('select', row)">
            <slot name="card" :row="row">{{ text(columns[0] ?? { key: '', label: '' }, row) }}</slot>
          </button>
        </li>
      </ul>
    </template>
    <slot name="footer" />
  </div>
</template>

<style scoped src="./data-list.css"></style>
