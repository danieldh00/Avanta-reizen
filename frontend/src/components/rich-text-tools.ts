/**
 * Settings and toolbar of the RichTextEditor: which TipTap parts are on, and one entry per toolbar button.
 */
import StarterKit from '@tiptap/starter-kit';
import type { Editor } from '@tiptap/vue-3';

/** Headings 2 and 3, bold, italic, underline, lists, quote and links; no code, rule or strike. */
export const richTextExtensions = [
  StarterKit.configure({
    heading: { levels: [2, 3] },
    code: false,
    codeBlock: false,
    horizontalRule: false,
    strike: false,
    // Would add an empty paragraph after a closing list or heading on the first click: the text then looks edited.
    trailingNode: false,
    link: {
      openOnClick: false,
      autolink: true,
      protocols: ['mailto', 'tel'],
      HTMLAttributes: { rel: null, target: null },
    },
  }),
];

export interface RichTextTool {
  key: string;
  /** Visible text and accessible name at once (axe: the name must contain the visible text). */
  title: string;
  active: () => boolean;
  run: () => void;
}

/** The toolbar buttons for one editor. */
export function richTextTools(editor: Editor): RichTextTool[] {
  const chain = () => editor.chain().focus();
  const tool = (key: string, title: string, mark: [string, Record<string, unknown>?], run: () => void) => ({
    key,
    title,
    active: () => editor.isActive(mark[0], mark[1]),
    run,
  });
  return [
    tool('h2', 'Kop', ['heading', { level: 2 }], () => chain().toggleHeading({ level: 2 }).run()),
    tool('h3', 'Tussenkop', ['heading', { level: 3 }], () => chain().toggleHeading({ level: 3 }).run()),
    tool('bold', 'Vet', ['bold'], () => chain().toggleBold().run()),
    tool('italic', 'Cursief', ['italic'], () => chain().toggleItalic().run()),
    tool('underline', 'Onderstreept', ['underline'], () => chain().toggleUnderline().run()),
    tool('bullets', 'Opsomming', ['bulletList'], () => chain().toggleBulletList().run()),
    tool('numbers', 'Genummerde lijst', ['orderedList'], () => chain().toggleOrderedList().run()),
    tool('quote', 'Citaat', ['blockquote'], () => chain().toggleBlockquote().run()),
  ];
}

/** Sets the link on the selection (or the link under the cursor), or removes it for an empty address. */
export function applyLinkAddress(editor: Editor, address: string): void {
  const chain = editor.chain().focus().extendMarkRange('link');
  const trimmed = address.trim();
  if (trimmed === '') chain.unsetLink().run();
  else chain.setLink({ href: trimmed }).run();
}
