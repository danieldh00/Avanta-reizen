<script setup lang="ts">
import { EditorContent, useEditor } from '@tiptap/vue-3';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import FormField from './FormField.vue';
import PhotoPicker from './PhotoPicker.vue';
import { cleanPastedHtml, editorHtml } from './rich-text-html';
import { richTextExtensions } from './rich-text-nodes';
import { applyLinkAddress, LINK_ERROR, linkAddress, richTextTools } from './rich-text-tools';
import type { RichTextPhotos } from './types';

// Formatted text with a small toolbar (TipTap, Daniël's choice 5 in the plan): headings, bold, italic, underline,
// lists, quote, links, a line, tables and, when the screen passes `photos`, photos from the library. The model is
// HTML; an empty editor gives ''. The server always cleans the HTML again (HtmlSanitizer), so this component only
// limits what can be made; it is no security boundary.
const model = defineModel<string>({ default: '' });

const { label, photos } = defineProps<{
  label: string;
  help?: string | undefined;
  error?: string | undefined;
  required?: boolean;
  photos?: RichTextPhotos | undefined;
}>();

// The editor itself is not reactive; this counter changes on every transaction so the toolbar state follows.
const revision = ref(0);

const editor = useEditor({
  content: model.value,
  extensions: richTextExtensions,
  // The CSP refuses the <style> TipTap would add; the same rules are in rich-text.css.
  injectCSS: false,
  editorProps: {
    attributes: { class: 'rich-text__content', role: 'textbox', 'aria-multiline': 'true', 'aria-label': label },
    transformPastedHTML: (html) => cleanPastedHtml(html, window.location.origin),
  },
  onTransaction: () => {
    revision.value += 1;
  },
  onUpdate: ({ editor: current }) => {
    model.value = editorHtml(current);
  },
});

watch(model, (html) => {
  const current = editor.value;
  if (current && html !== editorHtml(current)) current.commands.setContent(html, { emitUpdate: false });
});

onBeforeUnmount(() => editor.value?.destroy());

const allTools = computed(() => (editor.value ? richTextTools(editor.value) : []));
const tools = computed(() => allTools.value.filter((tool) => revision.value >= 0 && (tool.shown?.() ?? true)));
const pressed = (active: (() => boolean) | undefined) => (revision.value >= 0 && active ? active() : undefined);
const linkActive = () => editor.value?.isActive('link') ?? false;

const linkOpen = ref(false);
const linkText = ref('');
const linkError = ref(false);

function openLink(): void {
  linkText.value = String(editor.value?.getAttributes('link').href ?? '');
  linkError.value = false;
  linkOpen.value = true;
}

function applyLink(): void {
  const address = linkAddress(linkText.value);
  linkError.value = address === null;
  if (address === null) return;
  if (editor.value) applyLinkAddress(editor.value, address);
  linkOpen.value = false;
}

// The picker is only made after the first use: most texts get no photo.
const pickerUsed = ref(false);
const picking = ref(false);
const photoError = ref(false);

function pickPhoto(): void {
  pickerUsed.value = true;
  picking.value = true;
}

/** Puts the chosen photo at the cursor. */
async function insertPhoto([id]: string[]): Promise<void> {
  picking.value = false;
  photoError.value = false;
  if (id === undefined || photos === undefined) return;
  try {
    const { src, alt } = await photos.source(id);
    editor.value?.chain().focus().setImage({ src, alt }).run();
  } catch {
    photoError.value = true;
  }
}
</script>

<template>
  <FormField :label="label" :help="help" :error="error" :required="required">
    <template #default="field">
      <div class="rich-text" :class="{ 'rich-text--invalid': field.invalid }">
        <div class="rich-text__toolbar" role="toolbar" :aria-label="`Opmaak van ${label}`">
          <button
            v-for="tool in tools"
            :key="tool.key"
            type="button"
            class="rich-text__tool"
            :class="`rich-text__tool--${tool.key}`"
            :aria-pressed="pressed(tool.active)"
            @click="tool.run()"
          >
            {{ tool.title }}
          </button>
          <button type="button" class="rich-text__tool" :aria-pressed="pressed(linkActive)" @click="openLink">
            Link
          </button>
          <button v-if="photos" type="button" class="rich-text__tool" @click="pickPhoto">Foto</button>
        </div>
        <div v-if="linkOpen" class="rich-text__link">
          <label class="visually-hidden" :for="`${field.id}-link`">Adres van de link</label>
          <input
            :id="`${field.id}-link`"
            v-model="linkText"
            class="av-input"
            type="text"
            placeholder="https://… of /pagina/ (leeg = link weghalen)"
            :aria-invalid="linkError || undefined"
            :aria-describedby="linkError ? `${field.id}-link-error` : undefined"
            @keydown.enter.prevent="applyLink"
          />
          <button type="button" class="rich-text__tool" @click="applyLink">Toepassen</button>
          <button type="button" class="rich-text__tool" @click="linkOpen = false">Annuleren</button>
          <p v-if="linkError" :id="`${field.id}-link-error`" class="rich-text__error" role="alert">{{ LINK_ERROR }}</p>
        </div>
        <p v-if="photoError" class="rich-text__error" role="alert">
          De foto kon niet worden geladen. Probeer het opnieuw.
        </p>
        <EditorContent v-if="editor" :id="field.id" :editor="editor" :aria-describedby="field.describedBy" />
      </div>
    </template>
  </FormField>
  <PhotoPicker
    v-if="photos && pickerUsed"
    :open="picking"
    title="Foto in de tekst"
    :load="photos.load"
    @choose="insertPhoto"
    @cancel="picking = false"
  />
</template>

<style scoped src="./rich-text.css"></style>
