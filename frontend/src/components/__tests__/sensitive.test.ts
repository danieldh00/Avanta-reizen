import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import SensitiveBlock from '../SensitiveBlock.vue';
import { expectNoAxeViolations } from './axe';

describe('SensitiveBlock', () => {
  it('hides the contents until Toon and emits reveal', async () => {
    const wrapper = mount(SensitiveBlock, {
      props: { title: 'Kerkgenootschap', filled: true, canView: true },
      slots: { default: '<p>PKN</p>' },
    });
    expect(wrapper.text()).toContain('Afgeschermd; inzien wordt vastgelegd');
    expect(wrapper.text()).not.toContain('PKN');
    await expectNoAxeViolations(wrapper);

    await wrapper.get('button').trigger('click');
    expect(wrapper.emitted('reveal')).toHaveLength(1);

    await wrapper.setProps({ revealed: true });
    expect(wrapper.text()).toContain('PKN');
    expect(wrapper.get('button').text()).toBe('Verberg');
    await wrapper.get('button').trigger('click');
    expect(wrapper.emitted('hide')).toHaveLength(1);
    await expectNoAxeViolations(wrapper);
  });

  it('offers no Toon without the right or without data, and shows note and error', () => {
    const noRight = mount(SensitiveBlock, { props: { title: 'Identiteit', filled: true, canView: false } });
    expect(noRight.find('button').exists()).toBe(false);
    expect(noRight.text()).toContain('geen recht');

    const empty = mount(SensitiveBlock, {
      props: { title: 'Noodnummer', filled: false, canView: true, note: 'Toestemming ingetrokken', error: 'Mislukt' },
      slots: { actions: '<a href="#">Invullen</a>' },
    });
    expect(empty.find('button').exists()).toBe(false);
    expect(empty.text()).toContain('Niet ingevuld');
    expect(empty.text()).toContain('Toestemming ingetrokken');
    expect(empty.get('[role="alert"]').text()).toBe('Mislukt');
    expect(empty.find('.sensitive-block__actions').exists()).toBe(true);
  });
});
