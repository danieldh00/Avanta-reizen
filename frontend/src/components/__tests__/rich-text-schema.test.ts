import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { flushPromises, mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import RichTextEditor from '../RichTextEditor.vue';
import { cleanPastedHtml, tidyEditorHtml } from '../rich-text-html';

/** The tags the server keeps, read from its own list, so a tag added there fails here until the editor knows it. */
function allowedTags(): string[] {
  const path = join(import.meta.dirname, '../../../../backend/app/Support/Html/HtmlSanitizer.php');
  const list = /const ALLOWED = \[(.*?)\n {4}\];/s.exec(readFileSync(path, 'utf8'))?.[1] ?? '';
  return [...list.matchAll(/'([a-z0-9]+)' => \[/g)].map((match) => match[1] ?? '');
}

/** One example per tag, in the form it has in the imported texts. */
const EXAMPLES: Record<string, string> = {
  p: '<p>alinea</p>',
  br: '<p>een<br>twee</p>',
  hr: '<hr>',
  h2: '<h2>kop 2</h2>',
  h3: '<h3>kop 3</h3>',
  h4: '<h4>kop 4</h4>',
  h5: '<h5>kop 5</h5>',
  ul: '<ul><li><p>punt</p></li></ul>',
  ol: '<ol><li><p>punt</p></li></ol>',
  li: '<ul><li><p>punt</p></li></ul>',
  strong: '<p><strong>vet</strong></p>',
  em: '<p><em>cursief</em></p>',
  u: '<p><u>streep</u></p>',
  sup: '<p>m<sup>2</sup></p>',
  sub: '<p>H<sub>2</sub>O</p>',
  blockquote: '<blockquote><p>citaat</p></blockquote>',
  figure: '<figure><img src="/media/a.webp" alt="A"><figcaption>bijschrift</figcaption></figure>',
  figcaption:
    '<figure><a href="/x/"><img src="/media/a.webp" alt="A"></a><figcaption>bij <em>schrift</em></figcaption></figure>',
  table: '<table><tbody><tr><td>cel</td></tr></tbody></table>',
  thead: '<table><thead><tr><th>kop</th></tr></thead><tbody><tr><td>cel</td></tr></tbody></table>',
  tbody: '<table><tbody><tr><th>rij</th><td>cel</td></tr></tbody></table>',
  tr: '<table><tbody><tr><td>1</td></tr><tr><td>2</td></tr></tbody></table>',
  th: '<table><tbody><tr><th colspan="2">kop</th></tr><tr><td>1</td><td>2</td></tr></tbody></table>',
  td: '<table><tbody><tr><td rowspan="2">1</td><td>2</td></tr><tr><td>3</td></tr></tbody></table>',
  a: '<p><a href="/reis/" title="Titel">link</a></p>',
  img: '<p><img src="/media/a.webp" alt="A" width="400" height="300"> tekst</p>',
};
/** Tags that mean the same as another one and come back as that one. */
const SAME_AS: Record<string, string> = { b: 'strong', i: 'em' };

async function typeOneLetter(html: string): Promise<string> {
  const wrapper = mount(RichTextEditor, { props: { label: 'Tekst', modelValue: html }, attachTo: document.body });
  await flushPromises();
  const { editor } = (
    wrapper.vm as unknown as {
      $: { setupState: { editor: { commands: { insertContentAt: (at: number, text: string) => void } } } };
    }
  ).$.setupState;
  editor.commands.insertContentAt(1, 'x');
  const emitted = String((wrapper.emitted('update:modelValue') ?? []).at(-1)?.[0]);
  wrapper.unmount();
  return emitted;
}

describe('the editor keeps everything the server keeps', () => {
  it('has an example for every allowed tag', () => {
    expect(allowedTags().length).toBeGreaterThan(20);
    expect(allowedTags().filter((tag) => !(tag in EXAMPLES) && !(tag in SAME_AS))).toEqual([]);
  });

  it.each(Object.entries(EXAMPLES))('%s survives a typed letter', async (_tag, html) => {
    expect(await typeOneLetter(`<p>begin</p>${html}`)).toBe(`<p>xbegin</p>${html}`);
  });

  it.each(Object.entries(SAME_AS))('%s comes back as %s', async (tag, same) => {
    expect(await typeOneLetter(`<p>a <${tag}>b</${tag}></p>`)).toBe(`<p>xa <${same}>b</${same}></p>`);
  });
});

describe('tidyEditorHtml and cleanPastedHtml', () => {
  it('leaves text without tables or figures alone and keeps a cell with two paragraphs', () => {
    expect(tidyEditorHtml('<p>a &amp; b</p>')).toBe('<p>a &amp; b</p>');
    const cell = '<table><tbody><tr><td><p>een</p><p>twee</p></td></tr></tbody></table>';
    expect(tidyEditorHtml(cell)).toBe(cell);
  });

  it('drops pasted photos from elsewhere and keeps those of this site', () => {
    const html =
      '<p>a<img src="https://elders.example/x.jpg"><img src="//elders.example/y.jpg"><img src="file:///c:/z.png"></p>' +
      '<p><img src="https://site.example/media/a.webp"><img src="/media/b.webp"></p>';
    expect(cleanPastedHtml(html, 'https://site.example')).toBe(
      '<p>a</p><p><img src="/media/a.webp"><img src="/media/b.webp"></p>',
    );
    expect(cleanPastedHtml('<p>zonder</p>', 'https://site.example')).toBe('<p>zonder</p>');
  });
});
