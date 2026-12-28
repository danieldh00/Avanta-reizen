import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import BlockEditor from '../BlockEditor.vue';
import BlockFieldInput from '../BlockFieldInput.vue';
import { blockSummary, newBlock, newBlockId, type Block, type BlockCatalog } from '../blocks';
import type { PhotoTile } from '../types';
import { expectNoAxeViolations } from './axe';

const CATALOG: BlockCatalog = {
  types: [
    {
      type: 'kop',
      label: 'Kop',
      help: 'Een tussenkop.',
      home_only: false,
      style: { breedte: 'normaal' },
      fields: [
        { name: 'titel', label: 'Titel', kind: 'text', required: true, max: 200 },
        {
          name: 'niveau',
          label: 'Niveau',
          kind: 'select',
          required: false,
          max: null,
          choices: [
            { value: 'h2', label: 'Groot' },
            { value: 'h3', label: 'Klein' },
          ],
        },
      ],
    },
    {
      type: 'knoppen',
      label: 'Knoppen',
      help: '',
      home_only: false,
      style: {},
      fields: [
        {
          name: 'knoppen',
          label: 'Knop',
          kind: 'repeat',
          required: false,
          max: null,
          count: 2,
          fields: [
            { name: 'tekst', label: 'Tekst', kind: 'text', required: false, max: 60 },
            { name: 'link', label: 'Link', kind: 'link', required: false, max: 500 },
          ],
        },
      ],
    },
    {
      type: 'reizen',
      label: 'Reizen',
      help: '',
      home_only: false,
      style: {},
      fields: [
        {
          name: 'type',
          label: 'Reistype',
          kind: 'source',
          source: 'types',
          empty: 'Alle reistypes',
          required: false,
          max: null,
        },
        { name: 'foto', label: 'Foto', kind: 'image', required: false, max: null },
        { name: 'fotos', label: "Foto's", kind: 'images', required: false, max: null },
        { name: 'tekst', label: 'Tekst', kind: 'richtext', required: false, max: null },
        { name: 'video', label: 'Video', kind: 'youtube', required: false, max: null },
        { name: 'uitleg', label: 'Uitleg', kind: 'textarea', required: false, max: 400 },
      ],
    },
    { type: 'home-slider', label: 'Slider', help: '', home_only: true, style: {}, fields: [] },
  ],
  styles: [
    {
      name: 'breedte',
      label: 'Breedte',
      choices: [
        { value: 'normaal', label: 'Normaal' },
        { value: 'vol', label: 'Volle breedte' },
      ],
    },
  ],
  limits: { blocks: 3, trip_blocks: 5 },
  sources: { types: [{ value: 'kamperen', label: 'Kamperen' }] },
};

const TILES: PhotoTile[] = [{ id: 'p1', title: 'Kampvuur', alt: 'Vuur', thumbnailUrl: '/api-media/p1-400.webp' }];

function block(type: string, data: Record<string, unknown> = {}, id = newBlockId()): Block {
  return { id, type, data, style: {} };
}

function mountEditor(blocks: Block[], props: Record<string, unknown> = {}) {
  const fieldError = vi.fn((key: string): string | undefined => (key === 'blocks' ? undefined : undefined));
  const wrapper = mount(BlockEditor, {
    props: {
      modelValue: blocks,
      'onUpdate:modelValue': (value: Block[]) => wrapper.setProps({ modelValue: value }),
      catalog: CATALOG,
      load: vi.fn().mockResolvedValue({ tiles: TILES, hasMore: false }),
      fieldError,
      ...props,
    },
    attachTo: document.body,
  });
  return wrapper;
}

const lastBlocks = (wrapper: ReturnType<typeof mountEditor>): Block[] => {
  const emitted = wrapper.emitted('update:modelValue');
  return (emitted?.[emitted.length - 1]?.[0] ?? []) as Block[];
};

const buttonWith = (wrapper: ReturnType<typeof mountEditor>, text: string) => {
  const found = wrapper.findAll('button').find((button) => button.text().includes(text));
  if (!found) throw new Error(`No button "${text}"`);
  return found;
};

afterEach(() => {
  document.body.innerHTML = '';
});

describe('blocks helpers', () => {
  it('makes ids the server keeps and a short summary from the first text', () => {
    expect(newBlockId()).toMatch(/^b[0-9a-f]{12}$/);
    const type = CATALOG.types[0];
    if (!type) throw new Error('no type');
    expect(newBlock(type)).toMatchObject({ type: 'kop', data: {}, style: { breedte: 'normaal' } });
    expect(blockSummary(block('kop', { titel: 'Welkom' }), type)).toBe('Welkom');
    const rich = { ...type, fields: [{ name: 'html', label: 'Tekst', kind: 'richtext', required: false, max: null }] };
    expect(blockSummary(block('tekst', { html: '<p>Mooi <b>weer</b></p>' }), rich)).toBe('Mooi weer');
    expect(blockSummary(block('tekst', { html: '<p></p>' }), rich)).toBe('');
    expect(blockSummary(block('raket'), undefined)).toBe('');
  });
});

describe('BlockEditor', () => {
  it('adds a block of a chosen type, opened, and never a homepage type outside the homepage', async () => {
    const wrapper = mountEditor([]);
    expect(wrapper.text()).toContain('Nog geen blokken.');
    const select = wrapper.find('.block-editor__add select');
    expect(select.findAll('option').map((option) => option.text())).not.toContain('Slider');

    await select.setValue('kop');
    await buttonWith(wrapper, 'Blok toevoegen').trigger('click');
    expect(lastBlocks(wrapper)).toHaveLength(1);
    expect(wrapper.text()).toContain('Een tussenkop.');
    // A select field shows its first choice; the style its default.
    expect(
      wrapper.findAll('.block-editor__body select').map((element) => (element.element as HTMLSelectElement).value),
    ).toEqual(['h2', 'normaal']);

    await wrapper.find('.block-editor__body input').setValue('Welkom');
    expect(lastBlocks(wrapper)[0]?.data).toEqual({ titel: 'Welkom' });
    await wrapper.findAll('.block-editor__body select')[1]?.setValue('vol');
    expect(lastBlocks(wrapper)[0]?.style).toEqual({ breedte: 'vol' });
    await expectNoAxeViolations(wrapper);
  });

  it('offers homepage types on the homepage and stops at the limit', async () => {
    const wrapper = mountEditor([block('kop'), block('kop'), block('kop')], { homepage: true });
    expect(wrapper.find('.block-editor__add select').text()).toContain('Slider');
    await wrapper.find('.block-editor__add select').setValue('kop');
    expect(buttonWith(wrapper, 'Blok toevoegen').attributes('disabled')).toBeDefined();
  });

  it('moves, folds and removes blocks', async () => {
    const first = block('kop', { titel: 'Een' }, 'b000000000001');
    const second = block('kop', { titel: 'Twee' }, 'b000000000002');
    const wrapper = mountEditor([first, second]);
    expect(wrapper.text()).toContain('Een');
    expect(wrapper.find('.block-editor__body').exists()).toBe(false);

    await buttonWith(wrapper, 'Blok 1 omlaag').trigger('click');
    expect(lastBlocks(wrapper).map((item) => item.id)).toEqual(['b000000000002', 'b000000000001']);
    await buttonWith(wrapper, 'Blok 2 omhoog').trigger('click');
    expect(lastBlocks(wrapper).map((item) => item.id)).toEqual(['b000000000001', 'b000000000002']);

    await buttonWith(wrapper, '1. Kop').trigger('click');
    expect(wrapper.find('.block-editor__body').exists()).toBe(true);
    await buttonWith(wrapper, '1. Kop').trigger('click');
    expect(wrapper.find('.block-editor__body').exists()).toBe(false);

    await buttonWith(wrapper, 'Blok 1 weghalen').trigger('click');
    expect(lastBlocks(wrapper).map((item) => item.id)).toEqual(['b000000000002']);
  });

  it('opens a block with an error and shows the messages of the server', () => {
    const fieldError = (key: string) =>
      ({
        blocks: 'Te veel blokken.',
        'blocks.0.titel': 'Vul dit veld in.',
        'blocks.1.type': 'Dit blok kan alleen op de homepage.',
        'blocks.2.knoppen.0.link': 'Gebruik een geldige link.',
      })[key];
    const wrapper = mountEditor(
      [block('kop'), block('home-slider'), block('knoppen', { knoppen: [{ tekst: 'Ga', link: 'javascript:x' }] })],
      { fieldError, homepage: false },
    );
    expect(wrapper.text()).toContain('Te veel blokken.');
    expect(wrapper.text()).toContain('Vul dit veld in.');
    expect(wrapper.text()).toContain('Dit blok kan alleen op de homepage.');
    // An error in a row of a repeat opens the block too.
    expect(wrapper.text()).toContain('Gebruik een geldige link.');
  });

  it('edits rows of a repeat field up to their count', async () => {
    const wrapper = mountEditor([block('knoppen', { knoppen: [{ tekst: 'Een', link: '/' }] })]);
    await buttonWith(wrapper, '1. Knoppen').trigger('click');
    expect(wrapper.text()).toContain('Een pad op deze site');

    await buttonWith(wrapper, 'Knop toevoegen').trigger('click');
    expect(lastBlocks(wrapper)[0]?.data.knoppen).toEqual([{ tekst: 'Een', link: '/' }, {}]);
    expect(buttonWith(wrapper, 'Knop toevoegen').attributes('disabled')).toBeDefined();

    await wrapper.findAll('.block-field__row')[1]?.find('input').setValue('Twee');
    expect(lastBlocks(wrapper)[0]?.data.knoppen).toEqual([{ tekst: 'Een', link: '/' }, { tekst: 'Twee' }]);
    await buttonWith(wrapper, 'Knop 1 omlaag').trigger('click');
    expect(lastBlocks(wrapper)[0]?.data.knoppen).toEqual([{ tekst: 'Twee' }, { tekst: 'Een', link: '/' }]);
    await buttonWith(wrapper, 'Knop 2 omhoog').trigger('click');
    await buttonWith(wrapper, 'Knop 2 weghalen').trigger('click');
    expect(lastBlocks(wrapper)[0]?.data.knoppen).toEqual([{ tekst: 'Een', link: '/' }]);
    await expectNoAxeViolations(wrapper);
  });

  it('chooses from a site list, keeps an old value and picks photos with their tiles', async () => {
    const wrapper = mountEditor([block('reizen', { type: 'verdwenen', fotos: ['p1', 'p9'] })], {
      photos: { p9: { id: 'p9', title: 'Meer', alt: 'Meer', thumbnailUrl: null } },
    });
    await buttonWith(wrapper, '1. Reizen').trigger('click');
    const source = wrapper.find('.block-editor__body select');
    expect(source.findAll('option').map((option) => option.text())).toEqual([
      'Alle reistypes',
      'Kamperen',
      'verdwenen (niet meer in de lijst)',
    ]);
    await source.setValue('kamperen');
    expect(lastBlocks(wrapper)[0]?.data.type).toBe('kamperen');
    // Unknown photos still show, by a placeholder name.
    expect(wrapper.text()).toContain('Meer');
    expect(wrapper.text()).toContain('Foto');

    await buttonWith(wrapper, 'Foto kiezen').trigger('click');
    await flushPromises();
    await wrapper.find('.photo-grid__tile').trigger('click');
    await buttonWith(wrapper, 'Kiezen').trigger('click');
    expect(lastBlocks(wrapper)[0]?.data.foto).toBe('p1');
    await flushPromises();
    expect(wrapper.find('.photo-field img').attributes('src')).toBe('/api-media/p1-400.webp');

    await wrapper.find('.block-editor__body textarea').setValue('Uitleg');
    await wrapper.findAll('.block-editor__body input[type="text"]').at(-1)?.setValue('https://youtu.be/x');
    expect(lastBlocks(wrapper)[0]?.data).toMatchObject({ uitleg: 'Uitleg', video: 'https://youtu.be/x' });
  });
});

describe('BlockFieldInput', () => {
  it('draws a text field with its error and sends what is typed', async () => {
    const wrapper = mount(BlockFieldInput, {
      props: {
        field: { name: 'link', label: 'Link', kind: 'link', required: false, max: 500 },
        value: 42,
        errorKey: 'blocks.0.link',
        fieldError: (key: string) => (key === 'blocks.0.link' ? 'Gebruik een geldige link.' : undefined),
        photo: (id: string) => ({ id, title: 'Foto', alt: '', thumbnailUrl: null }),
        load: vi.fn().mockResolvedValue({ tiles: [], hasMore: false }),
      },
    });
    expect((wrapper.find('input').element as HTMLInputElement).value).toBe('');
    expect(wrapper.text()).toContain('Gebruik een geldige link.');
    await wrapper.find('input').setValue('/reis/');
    expect(wrapper.emitted('update')?.[0]).toEqual(['/reis/']);
  });
});
