<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import {
  createMenuItem,
  deleteMenuItem,
  MENU_NAMES,
  sortInput,
  updateMenuItem,
  type MenuItem,
  type MenuItemInput,
  type MenuName,
  type MenuTopItem,
} from '@/api/cms';
import {
  ActionBar,
  AppButton,
  ConfirmDialog,
  NoticeMessage,
  SelectInput,
  SidePanel,
  TextInput,
  showToast,
} from '@/components';
import { useSubmit } from '@/composables/useSubmit';

// Side panel of Menu's: a new item (null) or an existing one. A submenu only exists in the main menu, under a top
// item; deleting a top item also deletes its submenu.
const { item, defaultMenu, parents } = defineProps<{
  item: MenuItem | null;
  defaultMenu: MenuName;
  parents: readonly MenuTopItem[];
}>();
const emit = defineEmits<{ saved: [id: string]; removed: []; close: [] }>();

const MENU_LABELS: Record<MenuName, string> = { hoofd: 'Hoofdmenu', voet: 'Menu in de voettekst' };
const menuOptions = MENU_NAMES.map((value) => ({ value, label: MENU_LABELS[value] }));

const form = ref({
  menu: item?.menu ?? defaultMenu,
  parent: item?.parent_id ?? '',
  label: item?.label ?? '',
  href: item?.href ?? '',
  sort: String(item?.sort_order ?? 0),
});
const confirmDelete = ref(false);

const parentOptions = computed(() =>
  parents.filter((parent) => parent.id !== item?.id).map((parent) => ({ value: parent.id, label: parent.label })),
);
const childCount = computed(() => parents.find((parent) => parent.id === item?.id)?.children.length ?? 0);
watch(
  () => form.value.menu,
  (menu) => {
    if (menu !== 'hoofd') form.value.parent = '';
  },
);

function input(): MenuItemInput {
  return {
    menu: form.value.menu,
    parent_id: form.value.parent === '' ? null : form.value.parent,
    label: form.value.label.trim(),
    href: form.value.href.trim(),
    sort_order: sortInput(form.value.sort),
  };
}

const save = useSubmit(async () => {
  const result = item === null ? await createMenuItem(input()) : await updateMenuItem(item.id, input());
  showToast(item === null ? 'Menu-item aangemaakt.' : 'Menu-item opgeslagen.');
  emit('saved', result.id);
});

const remove = useSubmit(async () => {
  confirmDelete.value = false;
  if (item === null) return;
  await deleteMenuItem(item.id);
  showToast('Menu-item verwijderd.');
  emit('removed');
});

const error = computed(() => save.error.value ?? remove.error.value);
</script>

<template>
  <SidePanel :title="item?.label ?? 'Nieuw menu-item'" @close="emit('close')">
    <div class="menu-panel">
      <NoticeMessage v-if="error" tone="error">{{ error }}</NoticeMessage>
      <form id="menu-form" class="menu-panel" novalidate @submit.prevent="save.submit">
        <SelectInput
          v-model="form.menu"
          label="Menu"
          :options="menuOptions"
          required
          :error="save.fieldError('menu')"
        />
        <SelectInput
          v-if="form.menu === 'hoofd' && childCount === 0"
          v-model="form.parent"
          label="Onder"
          :options="parentOptions"
          placeholder="Bovenaan (geen submenu)"
          :error="save.fieldError('parent_id')"
        />
        <TextInput v-model="form.label" label="Tekst" required :maxlength="60" :error="save.fieldError('label')" />
        <TextInput
          v-model="form.href"
          label="Adres"
          help="Een pagina op deze site (begint met /) of een adres dat begint met https://."
          required
          :maxlength="300"
          :error="save.fieldError('href')"
        />
        <TextInput
          v-model="form.sort"
          label="Volgorde"
          help="Lager staat eerder."
          :error="save.fieldError('sort_order')"
        />
      </form>
    </div>
    <template #actions>
      <ActionBar>
        <template v-if="item" #start>
          <AppButton variant="danger" icon="trash" :busy="remove.busy.value" @click="confirmDelete = true">
            Verwijderen
          </AppButton>
        </template>
        <AppButton type="submit" form="menu-form" :busy="save.busy.value">Opslaan</AppButton>
      </ActionBar>
    </template>
  </SidePanel>
  <ConfirmDialog
    :open="confirmDelete"
    title="Menu-item verwijderen?"
    confirm-label="Verwijderen"
    danger
    @confirm="remove.submit"
    @cancel="confirmDelete = false"
  >
    {{ item?.label }} verdwijnt uit het menu{{
      childCount > 0 ? `, samen met ${String(childCount)} items in het submenu` : ''
    }}.
  </ConfirmDialog>
</template>

<style scoped>
.menu-panel {
  display: grid;
  gap: 1rem;
}
</style>
