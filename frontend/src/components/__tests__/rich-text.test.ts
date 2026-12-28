import { flushPromises, mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import { nextTick } from 'vue';
import PhotoPicker from '../PhotoPicker.vue';
import RichTextEditor from '../RichTextEditor.vue';
import { linkAddress } from '../rich-text-tools';
import type { RichTextPhotos } from '../types';
import { expectNoAxeViolations } from './axe';

describe('RichTextEditor', () => {
  it('shows the HTML of the model and a labelled toolbar', async () => {
    const wrapper = mount(RichTextEditor, {
      props: { label: 'Antwoord', modelValue: '<p>Hallo <strong>wereld</strong></p>' },
      attachTo: document.body,
    });
    await flushPromises();
    expect(wrapper.find('[role="textbox"]').html()).toContain('<strong>wereld</strong>');
    expect(wrapper.find('[role="toolbar"]').attributes('aria-label')).toBe('Opmaak van Antwoord');
    await expectNoAxeViolations(wrapper);
    wrapper.unmount();
  });

  it('applies bold through the toolbar and emits HTML', async () => {
    const wrapper = mount(RichTextEditor, {
      props: { label: 'Antwoord', modelValue: '<p>tekst</p>' },
      attachTo: document.body,
    });
    await flushPromises();
    const editor = (wrapper.vm as unknown as { $: { setupState: { editor: { commands: { selectAll: () => void } } } } })
      .$.setupState.editor;
    editor.commands.selectAll();
    await wrapper.find('button.rich-text__tool--bold').trigger('click');
    const emitted = wrapper.emitted('update:modelValue') ?? [];
    expect(emitted.at(-1)?.[0]).toBe('<p><strong>tekst</strong></p>');
    expect(wrapper.find('button.rich-text__tool--bold').attributes('aria-pressed')).toBe('true');
    wrapper.unmount();
  });

  it('sets and removes a link, and an empty editor gives an empty string', async () => {
    const wrapper = mount(RichTextEditor, {
      props: { label: 'Antwoord', modelValue: '<p>zie site</p>' },
      attachTo: document.body,
    });
    await flushPromises();
    const state = (
      wrapper.vm as unknown as {
        $: { setupState: { editor: { commands: { selectAll: () => void; clearContent: (emit: boolean) => void } } } };
      }
    ).$.setupState;
    state.editor.commands.selectAll();
    await wrapper
      .findAll('button')
      .find((button) => button.text() === 'Link')
      ?.trigger('click');
    await wrapper.find('input').setValue('/faq/');
    await wrapper.find('input').trigger('keydown', { key: 'Enter' });
    expect((wrapper.emitted('update:modelValue') ?? []).at(-1)?.[0]).toBe('<p><a href="/faq/">zie site</a></p>');
    expect(wrapper.find('input').exists()).toBe(false);

    state.editor.commands.selectAll();
    await wrapper
      .findAll('button')
      .find((button) => button.text() === 'Link')
      ?.trigger('click');
    expect((wrapper.find('input').element as HTMLInputElement).value).toBe('/faq/');
    await wrapper.find('input').setValue('');
    await wrapper
      .findAll('button')
      .find((button) => button.text() === 'Toepassen')
      ?.trigger('click');
    expect((wrapper.emitted('update:modelValue') ?? []).at(-1)?.[0]).toBe('<p>zie site</p>');

    await wrapper
      .findAll('button')
      .find((button) => button.text() === 'Link')
      ?.trigger('click');
    await wrapper
      .findAll('button')
      .find((button) => button.text() === 'Annuleren')
      ?.trigger('click');
    expect(wrapper.find('input').exists()).toBe(false);

    state.editor.commands.clearContent(true);
    expect((wrapper.emitted('update:modelValue') ?? []).at(-1)?.[0]).toBe('');
    wrapper.unmount();
  });

  it('follows a new model value from outside without emitting', async () => {
    const wrapper = mount(RichTextEditor, {
      props: { label: 'Antwoord', modelValue: '<p>een</p>' },
      attachTo: document.body,
    });
    await flushPromises();
    await wrapper.setProps({ modelValue: '<p>twee</p>' });
    await nextTick();
    expect(wrapper.find('[role="textbox"]').text()).toBe('twee');
    expect(wrapper.emitted('update:modelValue')).toBeUndefined();
    wrapper.unmount();
  });

  it('changes nothing when the user only clicks in a text that ends in a list or heading', async () => {
    for (const html of ['<h2>Kop</h2>', '<ul><li><p>punt</p></li></ul>']) {
      const wrapper = mount(RichTextEditor, {
        props: { label: 'Antwoord', modelValue: html },
        attachTo: document.body,
      });
      await flushPromises();
      const editor = (
        wrapper.vm as unknown as {
          $: {
            setupState: {
              editor: { commands: { focus: (position: null, options: { scrollIntoView: boolean }) => void } };
            };
          };
        }
      ).$.setupState.editor;
      // Without scrolling: that runs in a later frame and needs a layout, which jsdom does not have.
      editor.commands.focus(null, { scrollIntoView: false });
      await flushPromises();
      expect(wrapper.emitted('update:modelValue')).toBeUndefined();
      wrapper.unmount();
    }
  });

  it('runs every toolbar tool', async () => {
    const wrapper = mount(RichTextEditor, {
      props: { label: 'Antwoord', modelValue: '<p>regel</p>' },
      attachTo: document.body,
    });
    await flushPromises();
    const titles = ['Kop', 'Tussenkop', 'Cursief', 'Onderstreept', 'Opsomming', 'Genummerde lijst', 'Citaat'];
    for (const title of titles) {
      await wrapper
        .findAll('button')
        .find((candidate) => candidate.text() === title)
        ?.trigger('click');
    }
    expect((wrapper.emitted('update:modelValue') ?? []).length).toBeGreaterThan(0);
    wrapper.unmount();
  });

  it('completes a domain name or e-mail address and refuses what is no address', async () => {
    const wrapper = mount(RichTextEditor, {
      props: { label: 'Antwoord', modelValue: '<p>zie site</p>' },
      attachTo: document.body,
    });
    await flushPromises();
    const editor = (wrapper.vm as unknown as { $: { setupState: { editor: { commands: { selectAll: () => void } } } } })
      .$.setupState.editor;
    editor.commands.selectAll();
    const button = (text: string) => wrapper.findAll('button').find((candidate) => candidate.text() === text);
    await button('Link')?.trigger('click');
    await wrapper.find('input').setValue('javascript:alert(1)');
    await button('Toepassen')?.trigger('click');
    expect(wrapper.find('[role="alert"]').text()).toContain('Dit is geen adres');
    expect(wrapper.emitted('update:modelValue')).toBeUndefined();
    await expectNoAxeViolations(wrapper);
    await wrapper.find('input').setValue('www.voorbeeld.nl/reis/');
    await button('Toepassen')?.trigger('click');
    expect((wrapper.emitted('update:modelValue') ?? []).at(-1)?.[0]).toBe(
      '<p><a href="https://www.voorbeeld.nl/reis/">zie site</a></p>',
    );
    wrapper.unmount();
  });

  it('knows which typed text is an address', () => {
    expect(linkAddress(' ')).toBe('');
    expect(linkAddress('/reis/')).toBe('/reis/');
    expect(linkAddress('#kop')).toBe('#kop');
    expect(linkAddress('https://a.nl/x?y=1')).toBe('https://a.nl/x?y=1');
    expect(linkAddress('tel:+31 20 123')).toBe('tel:+31 20 123');
    expect(linkAddress('mailto:info@voorbeeld.nl')).toBe('mailto:info@voorbeeld.nl');
    expect(linkAddress('info@voorbeeld.nl')).toBe('mailto:info@voorbeeld.nl');
    for (const wrong of ['//elders.nl', 'klik hier', 'reis', 'https://', 'ftp://a.nl']) {
      expect(linkAddress(wrong)).toBeNull();
    }
  });

  it('inserts a table with a heading row and shows the buttons for a table inside it', async () => {
    const wrapper = mount(RichTextEditor, { props: { label: 'Antwoord', modelValue: '' }, attachTo: document.body });
    await flushPromises();
    const button = (text: string) => wrapper.findAll('button').find((candidate) => candidate.text() === text);
    expect(button('Rij erbij')).toBeUndefined();
    await button('Tabel')?.trigger('click');
    const html = () => String((wrapper.emitted('update:modelValue') ?? []).at(-1)?.[0]);
    expect(html()).toContain('<thead><tr><th></th><th></th><th></th></tr></thead><tbody><tr><td>');
    expect(button('Tabel')).toBeUndefined();
    await button('Rij erbij')?.trigger('click');
    await button('Kolom erbij')?.trigger('click');
    expect(html().match(/<tr>/g)).toHaveLength(4);
    expect(html().match(/<th>/g)).toHaveLength(4);
    await button('Kolom weg')?.trigger('click');
    await button('Rij weg')?.trigger('click');
    await button('Tabel weg')?.trigger('click');
    expect(html()).not.toContain('<table');
    await button('Lijn')?.trigger('click');
    expect(html()).toContain('<hr>');
    wrapper.unmount();
  });

  it('puts a photo from the library in the text, only where the screen allows it', async () => {
    const without = mount(RichTextEditor, { props: { label: 'Antwoord', modelValue: '' } });
    await flushPromises();
    expect(without.findAll('button').some((candidate) => candidate.text() === 'Foto')).toBe(false);
    without.unmount();

    const source = vi
      .fn<RichTextPhotos['source']>()
      .mockRejectedValueOnce(new Error('weg'))
      .mockResolvedValue({ src: '/media/a-1600.webp', alt: 'Kampvuur' });
    const tile = { id: 'p1', title: 'Vuur', alt: 'Kampvuur', thumbnailUrl: null };
    const wrapper = mount(RichTextEditor, {
      props: {
        label: 'Antwoord',
        modelValue: '',
        photos: { load: () => Promise.resolve({ tiles: [tile], hasMore: false }), source },
      },
      attachTo: document.body,
    });
    await flushPromises();
    await wrapper
      .findAll('button')
      .find((candidate) => candidate.text() === 'Foto')
      ?.trigger('click');
    const picker = wrapper.findComponent(PhotoPicker);
    expect(picker.props('open')).toBe(true);
    picker.vm.$emit('choose', ['p1']);
    await flushPromises();
    expect(wrapper.text()).toContain('De foto kon niet worden geladen');
    picker.vm.$emit('choose', ['p1']);
    await flushPromises();
    expect((wrapper.emitted('update:modelValue') ?? []).at(-1)?.[0]).toBe(
      '<p><img src="/media/a-1600.webp" alt="Kampvuur"></p>',
    );
    expect(wrapper.text()).not.toContain('kon niet worden geladen');
    wrapper.unmount();
  });
});
