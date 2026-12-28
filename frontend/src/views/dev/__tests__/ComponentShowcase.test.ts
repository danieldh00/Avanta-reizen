import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it } from 'vitest';
import { expectNoAxeViolations } from '@/components/__tests__/axe';
import { testRouter } from '@/components/__tests__/router';
import { activeToasts } from '@/components/toast';
import { devRoutes } from '@/router/dev-routes';
import ComponentShowcase from '../ComponentShowcase.vue';

const messages = () => activeToasts.value.map((toast) => toast.message).join(' ');

async function mountShowcase() {
  const router = await testRouter('/reizen');
  return mount(ComponentShowcase, { global: { plugins: [router] }, attachTo: document.body });
}

afterEach(() => {
  document.body.innerHTML = '';
});

describe('ComponentShowcase', () => {
  it('is a public development route', () => {
    expect(devRoutes.map((route) => [route.path, route.meta?.public])).toEqual([['/componenten', true]]);
  });

  it('shows the list with the first trip open in the panel, and passes axe', async () => {
    const wrapper = await mountShowcase();
    expect(wrapper.find('h1').text()).toBe('Reizen');
    expect(wrapper.find('.side-panel__title').text()).toBe('Kamperen in de Noorse fjorden');
    // Panel open: the low-priority columns (Reisleider, Prijs) are hidden.
    expect(wrapper.findAll('th').map((th) => th.text().replace(/[↑↓]/, '').trim())).toEqual([
      'Reis',
      'Vertrek',
      'Bezetting',
      'Status',
    ]);
    await expectNoAxeViolations(wrapper);
  });

  it('filters, sorts, switches the open trip and closes the panel', async () => {
    const wrapper = await mountShowcase();
    await wrapper.find('input[type="search"]').setValue('ijsland');
    expect(wrapper.findAll('tbody tr')).toHaveLength(1);
    await wrapper.find('input[type="search"]').setValue('');
    await wrapper.findAll('.filter-chips__chip')[1]?.trigger('click');
    expect(wrapper.findAll('tbody tr')).toHaveLength(1);
    await wrapper.findAll('.filter-chips__chip')[0]?.trigger('click');
    await wrapper.find('select').setValue('kamperen');
    expect(wrapper.findAll('tbody tr')).toHaveLength(2);
    await wrapper.find('select').setValue('');
    await wrapper.find('.data-list__sort').trigger('click');
    expect(wrapper.find('tbody .showcase-title').text()).toBe('Avontuur in Schotland');
    await wrapper.findAll('tbody tr')[1]?.trigger('click');
    expect(wrapper.find('.side-panel__title').text()).toBe('Kamperen in de Noorse fjorden');
    await wrapper.find('.side-panel__close').trigger('click');
    expect(wrapper.find('.side-panel').exists()).toBe(false);
    expect(wrapper.findAll('th')).toHaveLength(6);
  });

  it('saves with a toast, switches tabs and deletes after confirmation', async () => {
    const wrapper = await mountShowcase();
    const buttons = () => wrapper.findAll('.action-bar button');
    await buttons().at(-1)?.trigger('click');
    await flushPromises();
    expect(messages()).toContain('Reis opgeslagen');
    await wrapper.findAll('[role="tab"]')[1]?.trigger('click');
    expect(wrapper.find('.side-panel__body').text()).toContain('Dit tabblad');
    await buttons()[0]?.trigger('click');
    await flushPromises();
    await wrapper.findAll('dialog button')[1]?.trigger('click');
    await flushPromises();
    expect(wrapper.find('.side-panel').exists()).toBe(false);
    expect(messages()).toContain('Reis verwijderd');
  });

  it('blocks Opslaan while the amount is invalid', async () => {
    const wrapper = await mountShowcase();
    const money = wrapper.find('input[inputmode="decimal"]');
    await money.setValue('veel');
    await money.trigger('blur');
    expect(wrapper.findAll('.action-bar button').at(-1)?.attributes('disabled')).toBeDefined();
    // Another tab and back: Opslaan stays blocked and the message is shown again.
    await wrapper.findAll('[role="tab"]')[1]?.trigger('click');
    expect(wrapper.findAll('.action-bar button').at(-1)?.attributes('disabled')).toBeDefined();
    await wrapper.findAll('[role="tab"]')[0]?.trigger('click');
    expect(wrapper.find('.side-panel__body').text()).toContain('Vul een bedrag in');
    const moneyAgain = wrapper.find('input[inputmode="decimal"]');
    await moneyAgain.setValue('1.300,00');
    await moneyAgain.trigger('blur');
    expect(wrapper.findAll('.action-bar button').at(-1)?.attributes('disabled')).toBeUndefined();
  });

  it('cancels the panel and the confirmation', async () => {
    const wrapper = await mountShowcase();
    await wrapper.findAll('.action-bar button')[0]?.trigger('click');
    await flushPromises();
    await wrapper.findAll('dialog button')[0]?.trigger('click');
    expect(wrapper.find('.side-panel').exists()).toBe(true);
    await wrapper.findAll('.action-bar button')[1]?.trigger('click');
    expect(wrapper.find('.side-panel').exists()).toBe(false);
  });
});
