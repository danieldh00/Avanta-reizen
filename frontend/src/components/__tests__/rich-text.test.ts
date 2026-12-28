import { flushPromises, mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import { nextTick } from 'vue';
import RichTextEditor from '../RichTextEditor.vue';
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
});
