import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import FileInput from '../FileInput.vue';
import PhotoGrid from '../PhotoGrid.vue';
import { expectNoAxeViolations } from './axe';

const TILES = [
  { id: 'a', title: 'Kamp in Zweden', alt: 'Tenten aan een meer', thumbnailUrl: '/api-media/a-400.webp' },
  { id: 'b', title: 'Nieuwe foto', alt: '', thumbnailUrl: null, status: 'Wordt verwerkt' },
];

describe('PhotoGrid', () => {
  it('shows thumbnails, the status of a photo without one, and marks the chosen photo', async () => {
    const wrapper = mount(PhotoGrid, { props: { items: TILES, selectedId: 'a', label: 'Foto’s' } });

    const image = wrapper.find('img');
    expect(image.attributes('src')).toBe('/api-media/a-400.webp');
    expect(image.attributes('alt')).toBe('Tenten aan een meer');
    expect(wrapper.text()).toContain('Wordt verwerkt');
    const buttons = wrapper.findAll('button');
    expect(buttons[0]?.attributes('aria-pressed')).toBe('true');
    expect(buttons[1]?.attributes('aria-pressed')).toBe('false');

    await buttons[1]?.trigger('click');
    expect(wrapper.emitted('select')?.[0]).toEqual(['b']);
    await expectNoAxeViolations(wrapper);
  });

  it('says there is no preview when a tile has neither image nor status', () => {
    const wrapper = mount(PhotoGrid, {
      props: { items: [{ id: 'c', title: 'Leeg', alt: '', thumbnailUrl: null }], label: 'Foto’s' },
    });
    expect(wrapper.text()).toContain('Geen voorbeeld');
  });
});

describe('FileInput', () => {
  it('emits the chosen files and empties the input', async () => {
    const wrapper = mount(FileInput, {
      props: { label: 'Foto toevoegen', accept: 'image/jpeg', multiple: true, help: 'Tot 15 MB.' },
    });
    const input = wrapper.find<HTMLInputElement>('input[type="file"]');
    const file = new File(['x'], 'kamp.jpg', { type: 'image/jpeg' });
    Object.defineProperty(input.element, 'files', { value: [file], configurable: true });

    await input.trigger('change');

    expect(wrapper.emitted('select')?.[0]).toEqual([[file]]);
    expect(input.attributes('accept')).toBe('image/jpeg');
    await expectNoAxeViolations(wrapper);
  });

  it('emits nothing when no file was chosen and shows an error', async () => {
    const wrapper = mount(FileInput, { props: { label: 'Foto toevoegen', error: 'Kies een foto.' } });
    await wrapper.find('input').trigger('change');
    expect(wrapper.emitted('select')).toBeUndefined();
    expect(wrapper.text()).toContain('Kies een foto.');
    expect(wrapper.find('input').attributes('aria-invalid')).toBe('true');
  });
});
