<script setup lang="ts">
import { EditorContent, useEditor } from '@tiptap/vue-3';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import FormField from './FormField.vue';
import { applyLinkAddress, richTextExtensions, richTextTools } from './rich-text-tools';

// Formatted text with a small toolbar (TipTap, Daniël's choice 5 in the plan): headings, bold, italic, underline,
// lists, quote and links. The model is HTML; an empty editor gives ''. The server always cleans the HTML again
// (HtmlSanitizer), so this component only limits what can be made; it is no security boundary.
const model = defineModel<string>({ default: '' });

const { label } = defineProps<{
  label: string;
  help?: string | undefined;
  error?: string | undefined;
  required?: boolean;
}>();

// The editor itself is not reactive; this counter changes on every transaction so the toolbar state follows.
const revision = ref(0);

const editor = useEditor({
  content: model.value,
  extensions: richTextExtensions,
  editorProps: {
    attributes: { class: 'rich-text__content', role: 'textbox', 'aria-multiline': 'true', 'aria-label': label },
  },
  onTransaction: () => {
    revision.value += 1;
  },
  onUpdate: ({ editor: current }) => {
    model.value = current.isEmpty ? '' : current.getHTML();
  },
});

watch(model, (html) => {
  const current = editor.value;
  if (!current) return;
  const shown = current.isEmpty ? '' : current.getHTML();
  if (html !== shown) current.commands.setContent(html, { emitUpdate: false });
});

onBeforeUnmount(() => editor.value?.destroy());

const tools = computed(() => (editor.value ? richTextTools(editor.value) : []));
const pressed = (active: () => boolean) => revision.value >= 0 && active();
const linkActive = () => editor.value?.isActive('link') ?? false;

const linkOpen = ref(false);
const linkAddress = ref('');

function openLink(): void {
  linkAddress.value = String(editor.value?.getAttributes('link').href ?? '');
  linkOpen.value = true;
}

function applyLink(): void {
  if (editor.value) applyLinkAddress(editor.value, linkAddress.value);
  linkOpen.value = false;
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
            :title="tool.title"
            :aria-label="tool.title"
            :aria-pressed="pressed(tool.active)"
            @click="tool.run()"
          >
            {{ tool.text }}
          </button>
          <button
            type="button"
            class="rich-text__tool"
            title="Link"
            :aria-pressed="pressed(linkActive)"
            @click="openLink"
          >
            Link
          </button>
        </div>
        <div v-if="linkOpen" class="rich-text__link">
          <label class="visually-hidden" :for="`${field.id}-link`">Adres van de link</label>
          <input
            :id="`${field.id}-link`"
            v-model="linkAddress"
            class="av-input"
            type="text"
            placeholder="https://… of /pagina/ (leeg = link weghalen)"
            @keydown.enter.prevent="applyLink"
          />
          <button type="button" class="rich-text__tool" @click="applyLink">Toepassen</button>
          <button type="button" class="rich-text__tool" @click="linkOpen = false">Annuleren</button>
        </div>
        <EditorContent v-if="editor" :id="field.id" :editor="editor" :aria-describedby="field.describedBy" />
      </div>
    </template>
  </FormField>
</template>

<style scoped>
.rich-text {
  border: 1px solid var(--av-line-strong);
  border-radius: var(--av-radius);
  background: var(--av-surface);
}
.rich-text--invalid {
  border-color: var(--av-danger);
}
.rich-text__toolbar,
.rich-text__link {
  display: flex;
  flex-wrap: wrap;
  gap: 0.25rem;
  padding: 0.35rem;
  border-bottom: 1px solid var(--av-line);
  background: var(--av-surface-alt);
}
.rich-text__link .av-input {
  flex: 1 1 14rem;
}
.rich-text__tool {
  min-height: 32px;
  padding: 0 0.6rem;
  border: 1px solid transparent;
  border-radius: var(--av-radius);
  background: none;
  color: var(--av-ink);
  font: 600 13px/1 var(--av-font);
  cursor: pointer;
}
.rich-text__tool:hover,
.rich-text__tool[aria-pressed='true'] {
  border-color: var(--av-line-strong);
  background: var(--av-surface);
}
.rich-text__tool--italic {
  font-style: italic;
}
.rich-text__tool--underline {
  text-decoration: underline;
}
.rich-text :deep(.rich-text__content) {
  min-height: 8rem;
  padding: 0.6rem 0.75rem;
  line-height: 1.55;
  color: var(--av-ink);
}
.rich-text :deep(.rich-text__content p) {
  margin: 0 0 0.6rem;
}
</style>
