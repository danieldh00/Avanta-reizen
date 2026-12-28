/**
 * The TipTap parts of the RichTextEditor. Everything the server keeps (HtmlSanitizer::ALLOWED) must have a place here:
 * TipTap drops what its schema does not know, and one typed letter would then wipe it from an imported text. The
 * contract test in __tests__/rich-text-schema.test.ts compares both lists.
 */
import Image from '@tiptap/extension-image';
import Subscript from '@tiptap/extension-subscript';
import Superscript from '@tiptap/extension-superscript';
import { Table, TableCell, TableHeader, TableRow } from '@tiptap/extension-table';
import StarterKit from '@tiptap/starter-kit';
import { Node } from '@tiptap/vue-3';

/** A figure of an imported text: a photo or table with a caption. */
const Figure = Node.create({
  name: 'figure',
  group: 'block',
  content: '(block | figcaption)+',
  defining: true,
  parseHTML: () => [{ tag: 'figure' }],
  renderHTML: () => ['figure', 0],
});

const Figcaption = Node.create({
  name: 'figcaption',
  content: 'inline*',
  defining: true,
  parseHTML: () => [{ tag: 'figcaption' }],
  renderHTML: () => ['figcaption', 0],
});

/** Marks a row that stood in <thead>; the schema knows rows only, rich-text-html.ts puts them back in one. */
export const HEAD_ROW = 'data-head';

const HeadAwareRow = TableRow.extend({
  addAttributes() {
    return {
      ...this.parent?.(),
      head: {
        default: false,
        parseHTML: (element: HTMLElement) =>
          element.hasAttribute(HEAD_ROW) || element.parentElement?.tagName === 'THEAD',
        renderHTML: (attributes: Record<string, unknown>) => (attributes.head === true ? { [HEAD_ROW]: '' } : {}),
      },
    };
  },
});

export const richTextExtensions = [
  StarterKit.configure({
    heading: { levels: [2, 3, 4, 5] },
    code: false,
    codeBlock: false,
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
  Subscript,
  Superscript,
  Image.configure({ inline: true }),
  Figure,
  Figcaption,
  // Without the inline widths of TipTap: the CSP refuses them and the server drops them.
  Table.extend({ renderHTML: () => ['table', ['tbody', 0]] }),
  HeadAwareRow,
  TableHeader,
  TableCell,
];

/** The table the toolbar inserts: a heading row and two rows of three cells. */
export function newTable(): Record<string, unknown> {
  const row = (type: string, head: boolean) => ({
    type: 'tableRow',
    attrs: { head },
    content: Array.from({ length: 3 }, () => ({ type, content: [{ type: 'paragraph' }] })),
  });
  return { type: 'table', content: [row('tableHeader', true), row('tableCell', false), row('tableCell', false)] };
}
