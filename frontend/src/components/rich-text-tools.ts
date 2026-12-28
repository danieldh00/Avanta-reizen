/**
 * Toolbar and links of the RichTextEditor: one entry per toolbar button, and what may be typed as a link.
 */
import type { Editor } from '@tiptap/vue-3';
import { newTable } from './rich-text-nodes';

export interface RichTextTool {
  key: string;
  /** Visible text and accessible name at once (axe: the name must contain the visible text). */
  title: string;
  /** Whether the text at the cursor has this format; a button that only inserts something has none. */
  active?: () => boolean;
  /** Shown only while this is true (the buttons for a table). */
  shown?: () => boolean;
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
  const inTable = () => editor.isActive('table');
  const tableTool = (key: string, title: string, run: () => void) => ({ key, title, shown: inTable, run });
  return [
    tool('h2', 'Kop', ['heading', { level: 2 }], () => chain().toggleHeading({ level: 2 }).run()),
    tool('h3', 'Tussenkop', ['heading', { level: 3 }], () => chain().toggleHeading({ level: 3 }).run()),
    tool('h4', 'Kleine kop', ['heading', { level: 4 }], () => chain().toggleHeading({ level: 4 }).run()),
    tool('bold', 'Vet', ['bold'], () => chain().toggleBold().run()),
    tool('italic', 'Cursief', ['italic'], () => chain().toggleItalic().run()),
    tool('underline', 'Onderstreept', ['underline'], () => chain().toggleUnderline().run()),
    tool('bullets', 'Opsomming', ['bulletList'], () => chain().toggleBulletList().run()),
    tool('numbers', 'Genummerde lijst', ['orderedList'], () => chain().toggleOrderedList().run()),
    tool('quote', 'Citaat', ['blockquote'], () => chain().toggleBlockquote().run()),
    { key: 'rule', title: 'Lijn', run: () => chain().setHorizontalRule().run() },
    { key: 'table', title: 'Tabel', shown: () => !inTable(), run: () => chain().insertContent(newTable()).run() },
    tableTool('row-add', 'Rij erbij', () => chain().addRowAfter().run()),
    tableTool('row-remove', 'Rij weg', () => chain().deleteRow().run()),
    tableTool('column-add', 'Kolom erbij', () => chain().addColumnAfter().run()),
    tableTool('column-remove', 'Kolom weg', () => chain().deleteColumn().run()),
    tableTool('table-remove', 'Tabel weg', () => chain().deleteTable().run()),
  ];
}

export const LINK_ERROR =
  'Dit is geen adres. Gebruik een pad op de site (/pagina/), https://…, een e-mailadres of tel:….';

/**
 * The address to store for what was typed: a domain name gets https://, an e-mail address mailto:. '' removes the
 * link; null means it is no address the site can use (it would become a dead link on the site or in a mail).
 */
export function linkAddress(typed: string): string | null {
  const text = typed.trim();
  if (text === '' || /^(\/(?!\/)|#)\S*$/.test(text)) return text;
  if (/^(https?:\/\/[^\s/]+\S*|mailto:[^\s@]+@\S+|tel:\+?[0-9 ()-]{3,})$/i.test(text)) return text;
  if (/^[^\s@/:]+@([a-z0-9-]+\.)+[a-z]{2,}$/i.test(text)) return `mailto:${text}`;
  if (/^([a-z0-9-]+\.)+[a-z]{2,}(:\d+)?([/?#]\S*)?$/i.test(text)) return `https://${text}`;
  return null;
}

/** Sets the link on the selection (or the link under the cursor), or removes it for an empty address. */
export function applyLinkAddress(editor: Editor, address: string): void {
  const chain = editor.chain().focus().extendMarkRange('link');
  if (address === '') chain.unsetLink().run();
  else chain.setLink({ href: address }).run();
}
