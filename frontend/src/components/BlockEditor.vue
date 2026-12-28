<script setup lang="ts">
import { computed, ref } from 'vue';
import AppButton from './AppButton.vue';
import BlockFieldInput from './BlockFieldInput.vue';
import SelectInput from './SelectInput.vue';
import { blockSummary, newBlock, type Block, type BlockCatalog } from './blocks';
import type { PhotoTile, RichTextPhotos } from './types';

// The blocks of a page or blog post, drawn from the catalog of the server: each block folds open to its fields and
// its style, can move up or down and be removed; at the bottom a block of any type can be added (homepage types only
// on the homepage). The list goes up on every change; the screen saves it as the concept. Errors of the server come
// in as `blocks.<n>.<field>`.
const blocks = defineModel<Block[]>({ required: true });

const {
  catalog,
  homepage,
  photos = {},
  load,
  textPhotos,
  fieldError,
} = defineProps<{
  catalog: BlockCatalog;
  homepage?: boolean;
  /** Tiles of the photos the blocks use, by id (from the API answer). */
  photos?: Record<string, PhotoTile>;
  load: (search: string) => Promise<PhotoTile[]>;
  /** Photos inside formatted text. */
  textPhotos?: RichTextPhotos | undefined;
  fieldError: (key: string) => string | undefined;
}>();

const open = ref(new Set<string>());
const addType = ref('');
// Tiles of photos picked in this session, so a new choice shows its thumbnail before the next save.
const picked = ref<Record<string, PhotoTile>>({});

const types = computed(() => new Map(catalog.types.map((type) => [type.type, type])));
const addable = computed(() =>
  catalog.types.filter((type) => homepage || !type.home_only).map((type) => ({ value: type.type, label: type.label })),
);
const full = computed(() => blocks.value.length >= catalog.limits.blocks);
const listError = computed(() => fieldError('blocks'));

function photo(id: string): PhotoTile {
  return picked.value[id] ?? photos[id] ?? { id, title: 'Deze foto bestaat niet meer', alt: '', thumbnailUrl: null };
}

async function loadAndRemember(search: string): Promise<PhotoTile[]> {
  const tiles = await load(search);
  picked.value = { ...picked.value, ...Object.fromEntries(tiles.map((tile) => [tile.id, tile])) };
  return tiles;
}

function toggle(id: string): void {
  const next = new Set(open.value);
  if (!next.delete(id)) next.add(id);
  open.value = next;
}

function change(index: number, part: 'data' | 'style', name: string, value: unknown): void {
  blocks.value = blocks.value.map((block, position) =>
    position === index ? { ...block, [part]: { ...block[part], [name]: value } } : block,
  );
}

function move(index: number, step: -1 | 1): void {
  const next = [...blocks.value];
  const [moved] = next.splice(index, 1);
  if (moved === undefined) return;
  next.splice(index + step, 0, moved);
  blocks.value = next;
}

function remove(index: number): void {
  blocks.value = blocks.value.filter((_, position) => position !== index);
}

function add(): void {
  const type = types.value.get(addType.value);
  if (type === undefined || full.value) return;
  const block = newBlock(type);
  blocks.value = [...blocks.value, block];
  open.value = new Set([...open.value, block.id]);
  addType.value = '';
}

/** A block with an error opens by itself, so the message is never hidden. */
function hasError(index: number): boolean {
  const block = blocks.value[index];
  const type = block ? types.value.get(block.type) : undefined;
  const path = `blocks.${String(index)}`;
  const rows = (name: string): number => {
    const value = block?.data[name];
    return Array.isArray(value) ? value.length : 0;
  };
  return (
    fieldError(`${path}.type`) !== undefined ||
    (type?.fields ?? []).some(
      ({ name, fields = [] }) =>
        fieldError(`${path}.${name}`) !== undefined ||
        Array.from({ length: rows(name) }, (_, row) => `${path}.${name}.${String(row)}`).some((rowPath) =>
          fields.some((sub) => fieldError(`${rowPath}.${sub.name}`) !== undefined),
        ),
    )
  );
}
</script>

<template>
  <section class="block-editor" aria-label="Blokken">
    <h3 class="block-editor__title">Blokken</h3>
    <p v-if="listError" class="block-editor__error" role="alert">{{ listError }}</p>
    <p v-if="blocks.length === 0" class="block-editor__none">Nog geen blokken.</p>
    <ol v-else class="block-editor__list">
      <li v-for="(block, index) in blocks" :key="block.id" class="block-editor__block">
        <div class="block-editor__head">
          <AppButton variant="outline" :aria-expanded="open.has(block.id) || hasError(index)" @click="toggle(block.id)">
            {{ index + 1 }}. {{ types.get(block.type)?.label ?? block.type }}
          </AppButton>
          <span class="block-editor__summary">{{ blockSummary(block, types.get(block.type)) }}</span>
          <span class="block-editor__actions">
            <AppButton variant="outline" icon="chevronUp" icon-only :disabled="index === 0" @click="move(index, -1)">
              Blok {{ index + 1 }} omhoog
            </AppButton>
            <AppButton
              variant="outline"
              icon="chevronDown"
              icon-only
              :disabled="index === blocks.length - 1"
              @click="move(index, 1)"
            >
              Blok {{ index + 1 }} omlaag
            </AppButton>
            <AppButton variant="outline" icon="trash" icon-only @click="remove(index)">
              Blok {{ index + 1 }} weghalen
            </AppButton>
          </span>
        </div>
        <p v-if="fieldError(`blocks.${String(index)}.type`)" class="block-editor__error" role="alert">
          {{ fieldError(`blocks.${String(index)}.type`) }}
        </p>
        <div v-if="open.has(block.id) || hasError(index)" class="block-editor__body">
          <p v-if="types.get(block.type)?.help" class="block-editor__help">{{ types.get(block.type)?.help }}</p>
          <BlockFieldInput
            v-for="field in types.get(block.type)?.fields ?? []"
            :key="field.name"
            :field="field"
            :value="block.data[field.name]"
            :error-key="`blocks.${String(index)}.${field.name}`"
            :field-error="fieldError"
            :sources="catalog.sources"
            :photo="photo"
            :load="loadAndRemember"
            :text-photos="textPhotos"
            @update="change(index, 'data', field.name, $event)"
          />
          <fieldset class="block-editor__style">
            <legend>Opmaak</legend>
            <SelectInput
              v-for="style in catalog.styles"
              :key="style.name"
              :model-value="block.style[style.name] ?? style.choices[0]?.value ?? ''"
              :label="style.label"
              :options="style.choices"
              @update:model-value="change(index, 'style', style.name, $event)"
            />
          </fieldset>
        </div>
      </li>
    </ol>
    <div class="block-editor__add">
      <SelectInput v-model="addType" label="Soort blok" :options="addable" placeholder="Kies een soort blok" />
      <AppButton variant="secondary" icon="plus" :disabled="addType === '' || full" @click="add">
        Blok toevoegen
      </AppButton>
    </div>
  </section>
</template>

<style scoped src="./block-editor.css"></style>
