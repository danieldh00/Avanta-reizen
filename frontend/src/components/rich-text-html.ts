/**
 * The HTML that leaves and enters the RichTextEditor. TipTap writes tables and figures a little differently from the
 * imported texts (paragraphs in every cell, no <thead>); this puts them back, so editing one word changes one word.
 */
import { HEAD_ROW } from './rich-text-nodes';

/** Replaces a paragraph by its content. */
function unwrap(paragraph: Element): void {
  paragraph.replaceWith(...paragraph.childNodes);
}

function tidyTable(table: HTMLTableElement): void {
  const headRows: Element[] = [];
  for (const row of table.querySelectorAll('tr')) {
    if (row.hasAttribute(HEAD_ROW) && headRows.length === row.rowIndex) headRows.push(row);
    row.removeAttribute(HEAD_ROW);
  }
  if (headRows.length > 0) {
    const head = table.ownerDocument.createElement('thead');
    head.append(...headRows);
    table.prepend(head);
  }
  for (const body of table.tBodies) if (body.rows.length === 0) body.remove();
  for (const cell of table.querySelectorAll('td, th')) {
    for (const span of ['colspan', 'rowspan']) if (cell.getAttribute(span) === '1') cell.removeAttribute(span);
    const [only] = cell.children;
    if (cell.childNodes.length === 1 && only?.tagName === 'P') unwrap(only);
  }
}

/** The HTML of the editor in the form the site stores. */
export function tidyEditorHtml(html: string): string {
  if (!/<(table|figure)\b/.test(html)) return html;
  const body = new DOMParser().parseFromString(html, 'text/html').body;
  body.querySelectorAll('table').forEach(tidyTable);
  for (const paragraph of body.querySelectorAll('figure > p')) {
    if (paragraph.textContent.trim() === '' && paragraph.querySelector('img') !== null) unwrap(paragraph);
  }
  return body.innerHTML;
}

/**
 * Pasted HTML without photos from elsewhere (another site, Word): those would stay on someone else's server or do not
 * load at all. A photo of this site stays, with an address that also works on another domain name.
 */
export function cleanPastedHtml(html: string, origin: string): string {
  if (!/<img\b/i.test(html)) return html;
  const body = new DOMParser().parseFromString(html, 'text/html').body;
  for (const image of body.querySelectorAll('img')) {
    const source = image.getAttribute('src') ?? '';
    const local = source.startsWith(`${origin}/`) ? source.slice(origin.length) : source;
    if (/^\/(?!\/)/.test(local)) image.setAttribute('src', local);
    else image.remove();
  }
  return body.innerHTML;
}

/** The HTML of the editor as it is stored; '' when nothing was made. TipTap calls a table with empty cells empty too. */
export function editorHtml(editor: { isEmpty: boolean; getHTML: () => string }): string {
  const html = editor.getHTML();
  return editor.isEmpty && !/<(table|img|hr)\b/.test(html) ? '' : tidyEditorHtml(html);
}
