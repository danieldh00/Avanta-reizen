import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import PhotoField from '../PhotoField.vue';
import PhotoGrid from '../PhotoGrid.vue';
import PhotoListField from '../PhotoListField.vue';
import PhotoPicker from '../PhotoPicker.vue';
import type { PhotoTile } from '../types';
import { expectNoAxeViolations } from './axe';

const TILES: PhotoTile[] = [
  { id: 'a', title: 'Kampvuur', alt: 'Vuur bij de tenten', thumbnailUrl: '/api-media/a-400.webp' },
  { id: 'b', title: 'Meer', alt: 'Een meer', thumbnailUrl: '/api-media/b-400.webp' },
  { id: 'c', title: 'Berg', alt: 'Een berg', thumbnailUrl: null },
];

const PAGE = { tiles: TILES, hasMore: false };

const buttonWith = (wrapper: ReturnType<typeof mount>, text: string) => {
  const found = wrapper.findAll('button').find((button) => button.text().includes(text));
  if (!found) throw new Error(`No button "${text}"`);
  return found;
};

afterEach(() => {
  vi.useRealTimers();
  document.body.innerHTML = '';
});

describe('PhotoGrid with several chosen', () => {
  it('marks every chosen photo', () => {
    const wrapper = mount(PhotoGrid, { props: { items: TILES, selectedIds: ['a', 'c'], label: 'Foto’s' } });
    expect(wrapper.findAll('button').map((button) => button.attributes('aria-pressed'))).toEqual([
      'true',
      'false',
      'true',
    ]);
  });
});

describe('PhotoPicker', () => {
  it('loads on open, searches after a pause and returns one choice', async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true });
    const load = vi.fn().mockResolvedValue(PAGE);
    const wrapper = mount(PhotoPicker, { props: { open: true, title: 'Foto kiezen', load }, attachTo: document.body });
    await flushPromises();
    expect(load).toHaveBeenCalledWith('', 1);

    await wrapper.find('input[type="search"]').setValue(' meer ');
    vi.advanceTimersByTime(300);
    await flushPromises();
    expect(load).toHaveBeenLastCalledWith('meer', 1);

    const tiles = wrapper.findAll('.photo-grid__tile');
    await tiles[0]?.trigger('click');
    await tiles[1]?.trigger('click');
    await buttonWith(wrapper, 'Kiezen').trigger('click');
    expect(wrapper.emitted('choose')?.[0]).toEqual([['b']]);
    vi.useRealTimers();
    await expectNoAxeViolations(wrapper);
  });

  it('switches photos on and off in multiple mode and counts them', async () => {
    const load = vi.fn().mockResolvedValue(PAGE);
    const wrapper = mount(PhotoPicker, {
      props: { open: true, title: 'Toevoegen', multiple: true, initial: ['c'], load },
      attachTo: document.body,
    });
    await flushPromises();
    const tiles = wrapper.findAll('.photo-grid__tile');
    await tiles[1]?.trigger('click');
    await tiles[2]?.trigger('click');
    await tiles[0]?.trigger('click');
    await buttonWith(wrapper, 'Kiezen (2)').trigger('click');
    expect(wrapper.emitted('choose')?.[0]).toEqual([['b', 'a']]);

    await buttonWith(wrapper, 'Annuleren').trigger('click');
    expect(wrapper.emitted('cancel')).toHaveLength(1);
  });

  it('adds the next page with "Toon meer" and starts over on a new search', async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true });
    const [first, second, third] = TILES as [PhotoTile, PhotoTile, PhotoTile];
    const load = vi
      .fn()
      .mockResolvedValueOnce({ tiles: [first, second], hasMore: true })
      .mockResolvedValueOnce({ tiles: [second, third], hasMore: false })
      .mockResolvedValueOnce({ tiles: [third], hasMore: false });
    const wrapper = mount(PhotoPicker, { props: { open: true, title: 'Foto', load }, attachTo: document.body });
    await flushPromises();
    await wrapper.findAll('.photo-grid__tile')[0]?.trigger('click');
    await buttonWith(wrapper, 'Toon meer').trigger('click');
    await flushPromises();
    expect(load).toHaveBeenLastCalledWith('', 2);
    // A photo that moved to the next page meanwhile is shown once, and the choice stays.
    expect(wrapper.findAll('.photo-grid__tile')).toHaveLength(3);
    expect(wrapper.findAll('[aria-pressed="true"]')).toHaveLength(1);
    expect(wrapper.text()).not.toContain('Toon meer');

    await wrapper.find('input[type="search"]').setValue('berg');
    vi.advanceTimersByTime(300);
    await flushPromises();
    expect(load).toHaveBeenLastCalledWith('berg', 1);
    expect(wrapper.findAll('.photo-grid__tile')).toHaveLength(1);
  });

  it('shows an empty state and an error that can be retried', async () => {
    const load = vi
      .fn()
      .mockResolvedValueOnce({ tiles: [], hasMore: false })
      .mockRejectedValueOnce(new Error('weg'))
      .mockResolvedValue(PAGE);
    const wrapper = mount(PhotoPicker, { props: { open: false, title: 'Foto', load }, attachTo: document.body });
    expect(load).not.toHaveBeenCalled();
    await wrapper.setProps({ open: true });
    await flushPromises();
    expect(wrapper.text()).toContain("Geen foto's gevonden");

    await wrapper.setProps({ open: false });
    await wrapper.setProps({ open: true });
    await flushPromises();
    await buttonWith(wrapper, 'Opnieuw').trigger('click');
    await flushPromises();
    expect(wrapper.findAll('.photo-grid__tile')).toHaveLength(3);
  });
});

describe('PhotoField', () => {
  it('shows the photo, picks another and removes it', async () => {
    const load = vi.fn().mockResolvedValue(PAGE);
    const wrapper = mount(PhotoField, {
      props: { label: 'Portret', photo: TILES[0] ?? null, load, error: 'Kies een foto die klaar is.' },
      attachTo: document.body,
    });
    expect(wrapper.find('.photo-field__image').attributes('alt')).toBe('Vuur bij de tenten');
    expect(wrapper.find('[role="alert"]').text()).toBe('Kies een foto die klaar is.');

    await buttonWith(wrapper, 'Foto kiezen').trigger('click');
    await flushPromises();
    await buttonWith(wrapper, 'Kiezen').trigger('click');
    expect(wrapper.emitted('change')).toBeUndefined();

    await buttonWith(wrapper, 'Foto kiezen').trigger('click');
    await flushPromises();
    await wrapper.findAll('.photo-grid__tile')[1]?.trigger('click');
    await buttonWith(wrapper, 'Kiezen').trigger('click');
    expect(wrapper.emitted('change')?.[0]).toEqual(['b']);

    await buttonWith(wrapper, 'Geen foto').trigger('click');
    expect(wrapper.emitted('change')?.[1]).toEqual([null]);
    await expectNoAxeViolations(wrapper);
  });

  it('says when there is no photo, or names one without thumbnail', async () => {
    const load = vi.fn().mockResolvedValue([]);
    const wrapper = mount(PhotoField, { props: { label: 'Foto', photo: null, load } });
    expect(wrapper.text()).toContain('Nog geen foto.');
    expect(wrapper.text()).not.toContain('Geen foto');
    await wrapper.setProps({ photo: TILES[2] ?? null });
    expect(wrapper.find('.photo-field__none').text()).toBe('Berg');
  });
});

describe('PhotoListField', () => {
  it('moves, removes and adds photos and emits the new order', async () => {
    const load = vi.fn().mockResolvedValue(PAGE);
    const wrapper = mount(PhotoListField, {
      props: { label: 'Galerij', photos: TILES.slice(0, 2), load, error: 'Te veel' },
      attachTo: document.body,
    });
    expect(wrapper.findAll('.photo-list-field__item')).toHaveLength(2);
    expect(buttonWith(wrapper, 'Kampvuur eerder').attributes('disabled')).toBeDefined();
    expect(buttonWith(wrapper, 'Meer later').attributes('disabled')).toBeDefined();

    await buttonWith(wrapper, 'Kampvuur later').trigger('click');
    await buttonWith(wrapper, 'Meer eerder').trigger('click');
    await buttonWith(wrapper, 'Kampvuur weghalen').trigger('click');
    expect(wrapper.emitted('change')).toEqual([[['b', 'a']], [['b', 'a']], [['b']]]);

    await buttonWith(wrapper, "Foto's toevoegen").trigger('click');
    await flushPromises();
    const tiles = wrapper.findAll('.photo-grid__tile');
    await tiles[2]?.trigger('click');
    await tiles[0]?.trigger('click');
    await buttonWith(wrapper, 'Kiezen (2)').trigger('click');
    expect(wrapper.emitted('change')?.[3]).toEqual([['a', 'b', 'c']]);
    expect(wrapper.text()).toContain('Te veel');
    await expectNoAxeViolations(wrapper);
  });

  it('adds nothing new, stops at the maximum and says when it is empty', async () => {
    const load = vi.fn().mockResolvedValue(PAGE);
    const wrapper = mount(PhotoListField, {
      props: { label: 'Galerij', photos: TILES.slice(0, 1), load, max: 2 },
      attachTo: document.body,
    });
    await buttonWith(wrapper, "Foto's toevoegen").trigger('click');
    await flushPromises();
    const tiles = wrapper.findAll('.photo-grid__tile');
    await tiles[0]?.trigger('click');
    await buttonWith(wrapper, 'Kiezen').trigger('click');
    expect(wrapper.emitted('change')).toBeUndefined();

    await buttonWith(wrapper, "Foto's toevoegen").trigger('click');
    await flushPromises();
    await wrapper.findAll('.photo-grid__tile')[1]?.trigger('click');
    await wrapper.findAll('.photo-grid__tile')[2]?.trigger('click');
    await buttonWith(wrapper, 'Kiezen (2)').trigger('click');
    expect(wrapper.emitted('change')?.[0]).toEqual([['a', 'b']]);

    await wrapper.setProps({ photos: TILES.slice(0, 2) });
    expect(buttonWith(wrapper, "Foto's toevoegen").attributes('disabled')).toBeDefined();
    await wrapper.setProps({ photos: [] });
    expect(wrapper.text()).toContain("Nog geen foto's.");
  });
});
