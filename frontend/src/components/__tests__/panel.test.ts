import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import ActionBar from '../ActionBar.vue';
import ConfirmDialog from '../ConfirmDialog.vue';
import PageHeader from '../PageHeader.vue';
import PanelTabs from '../PanelTabs.vue';
import SidePanel from '../SidePanel.vue';
import SplitView from '../SplitView.vue';
import PageContainer from '../PageContainer.vue';
import { expectNoAxeViolations } from './axe';

const TABS = [
  { key: 'gegevens', label: 'Gegevens' },
  { key: 'vertrekken', label: 'Vertrekken' },
  { key: 'aanmeldingen', label: 'Aanmeldingen', count: 13 },
];

describe('PageHeader', () => {
  it('shows title, subtitle and actions', async () => {
    const wrapper = mount(PageHeader, {
      props: { title: 'Reizen', subtitle: '42 reizen' },
      slots: { actions: '<a href="#">Nieuw</a>' },
    });
    expect(wrapper.find('h1').text()).toBe('Reizen');
    expect(wrapper.text()).toContain('42 reizen');
    expect(wrapper.find('.page-header__actions').exists()).toBe(true);
    await expectNoAxeViolations(wrapper);
    expect(
      mount(PageHeader, { props: { title: 'Leeg' } })
        .find('.page-header__actions')
        .exists(),
    ).toBe(false);
  });
});

describe('ActionBar', () => {
  it('puts the start slot left and the default slot right', () => {
    const wrapper = mount(ActionBar, { slots: { start: '<b>Verwijderen</b>', default: '<i>Opslaan</i>' } });
    expect(wrapper.find('.action-bar__start').text()).toBe('Verwijderen');
    expect(wrapper.find('.action-bar__end').text()).toBe('Opslaan');
  });
});

describe('PanelTabs', () => {
  it('selects by click and arrow keys, wrapping around', async () => {
    const wrapper = mount(PanelTabs, {
      props: { tabs: TABS, label: 'Onderdelen', modelValue: 'gegevens' },
      attachTo: document.body,
    });
    const tabs = wrapper.findAll('[role="tab"]');
    expect(tabs[0]?.attributes()).toMatchObject({ 'aria-selected': 'true', tabindex: '0' });
    expect(tabs[2]?.text()).toBe('Aanmeldingen (13)');
    await tabs[1]?.trigger('click');
    await wrapper.trigger('keydown', { key: 'ArrowRight' });
    await wrapper.trigger('keydown', { key: 'ArrowRight' });
    await wrapper.trigger('keydown', { key: 'ArrowLeft' });
    expect(wrapper.emitted('update:modelValue')).toEqual([
      ['vertrekken'],
      ['aanmeldingen'],
      ['gegevens'],
      ['aanmeldingen'],
    ]);
    expect(document.activeElement?.textContent).toContain('Aanmeldingen');
    await expectNoAxeViolations(wrapper);
    wrapper.unmount();
  });
});

describe('SidePanel', () => {
  it('names the region by its title, focuses it and closes by button, back link and Escape', async () => {
    const wrapper = mount(SidePanel, {
      props: { title: 'Kamperen in Noorwegen', subtitle: 'Gewijzigd gisteren', backLabel: 'Terug naar Reizen' },
      slots: {
        badge: '<span>Gepubliceerd</span>',
        tabs: '<div>tabs</div>',
        default: '<p>inhoud</p>',
        actions: '<div>knoppen</div>',
      },
      attachTo: document.body,
    });
    const heading = wrapper.find('h2');
    expect(wrapper.find('section').attributes('aria-labelledby')).toBe(heading.attributes('id'));
    expect(document.activeElement).toBe(heading.element);
    expect(wrapper.text()).toContain('Terug naar Reizen');
    await wrapper.find('.side-panel__close').trigger('click');
    await wrapper.find('.side-panel__back').trigger('click');
    await wrapper.find('section').trigger('keydown', { key: 'Escape' });
    expect(wrapper.emitted('close')).toHaveLength(3);
    await expectNoAxeViolations(wrapper);
    wrapper.unmount();
  });
});

describe('SplitView', () => {
  it('shows the panel only when open', async () => {
    const wrapper = mount(SplitView, {
      props: { panelOpen: false },
      slots: { default: '<p>lijst</p>', panel: '<p>paneel</p>' },
    });
    expect(wrapper.find('.split-view__panel').exists()).toBe(false);
    await wrapper.setProps({ panelOpen: true });
    expect(wrapper.find('.split-view__panel').text()).toBe('paneel');
    expect(wrapper.classes()).toContain('split-view--open');
  });
});

describe('PageContainer', () => {
  it('wraps the screen in the standard padding', () => {
    const wrapper = mount(PageContainer, { slots: { default: '<p>inhoud</p>' } });
    expect(wrapper.classes()).toContain('page-container');
    expect(wrapper.text()).toBe('inhoud');
  });
});

describe('ConfirmDialog', () => {
  it('opens as a dialog, focuses Annuleren and reports the choice', async () => {
    const wrapper = mount(ConfirmDialog, {
      props: { open: false, title: 'Deelnemer wissen?', confirmLabel: 'Wissen', danger: true },
      slots: { default: 'Dit kan niet ongedaan worden gemaakt.' },
      attachTo: document.body,
    });
    const dialog = wrapper.find('dialog');
    expect(dialog.attributes('open')).toBeUndefined();
    await wrapper.setProps({ open: true });
    await new Promise((resolve) => setTimeout(resolve));
    expect(dialog.attributes('open')).toBeDefined();
    expect(document.activeElement?.textContent).toContain('Annuleren');
    const [cancel, confirm] = wrapper.findAll('button');
    expect(confirm?.classes()).toContain('app-button--danger');
    await confirm?.trigger('click');
    await cancel?.trigger('click');
    await dialog.trigger('cancel');
    expect(wrapper.emitted('confirm')).toHaveLength(1);
    expect(wrapper.emitted('cancel')).toHaveLength(2);
    await expectNoAxeViolations(wrapper);
    await wrapper.setProps({ open: false });
    await new Promise((resolve) => setTimeout(resolve));
    expect(dialog.attributes('open')).toBeUndefined();
    wrapper.unmount();
  });

  it('keeps Escape inside the dialog, so the panel around it stays open', async () => {
    const wrapper = mount(
      {
        components: { ConfirmDialog, SidePanel },
        template: '<SidePanel title="Reis"><ConfirmDialog open title="Zeker?" /></SidePanel>',
      },
      { attachTo: document.body },
    );
    await wrapper.get('dialog button').trigger('keydown', { key: 'Escape' });
    expect(wrapper.getComponent(SidePanel).emitted('close')).toBeUndefined();
    await wrapper.get('h2').trigger('keydown', { key: 'Escape' });
    expect(wrapper.getComponent(SidePanel).emitted('close')).toHaveLength(1);
    wrapper.unmount();
  });

  it('uses showModal and close where the browser has them', async () => {
    const calls: string[] = [];
    HTMLDialogElement.prototype.showModal = function showModal(this: HTMLDialogElement) {
      calls.push('showModal');
      this.setAttribute('open', '');
    };
    HTMLDialogElement.prototype.close = function close(this: HTMLDialogElement) {
      calls.push('close');
      this.removeAttribute('open');
    };
    const wrapper = mount(ConfirmDialog, { props: { open: true, title: 'Versturen?' }, attachTo: document.body });
    await new Promise((resolve) => setTimeout(resolve));
    await wrapper.setProps({ open: false });
    await new Promise((resolve) => setTimeout(resolve));
    expect(calls).toEqual(['showModal', 'close']);
    expect(wrapper.findAll('button')[1]?.classes()).toContain('app-button--primary');
    wrapper.unmount();
    Reflect.deleteProperty(HTMLDialogElement.prototype, 'showModal');
    Reflect.deleteProperty(HTMLDialogElement.prototype, 'close');
  });
});
