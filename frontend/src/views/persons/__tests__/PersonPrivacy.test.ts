import type * as PersonsApi from '@/api/persons';
import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { ApiValidationError } from '@/api/errors';
import { expectNoAxeViolations } from '@/components/__tests__/axe';
import PersonPrivacy from '../PersonPrivacy.vue';
import { ANNE_ID, anne } from './fixtures';

const api = vi.hoisted(() => ({ erasePerson: vi.fn() }));
vi.mock('@/api/persons', async (original) => ({ ...(await original<typeof PersonsApi>()), ...api }));

describe('PersonPrivacy', () => {
  afterEach(() => {
    vi.resetAllMocks();
    document.body.innerHTML = '';
  });

  it('links the inspection export and erases after typing WISSEN', async () => {
    const erased = anne({ anonymized_at: '2026-12-12T09:00:00+01:00', last_name: '(verwijderd)' });
    api.erasePerson.mockResolvedValueOnce(erased);
    const wrapper = mount(PersonPrivacy, { props: { person: anne() }, attachTo: document.body });
    await expectNoAxeViolations(wrapper);
    expect(wrapper.get('a').attributes('href')).toBe(`/api/deelnemers/${ANNE_ID}/inzage.xlsx`);

    await wrapper.get('input[type="text"]').setValue('WISSEN');
    await wrapper.get('form').trigger('submit');
    await flushPromises();

    expect(api.erasePerson).toHaveBeenCalledWith(ANNE_ID, { confirmation: 'WISSEN', ongoing: false });
    expect(wrapper.emitted('changed')).toEqual([[erased]]);
  });

  it('asks for the extra choice when there is an ongoing booking', async () => {
    api.erasePerson.mockRejectedValueOnce(
      new ApiValidationError('Lopende aanmelding', { ongoing: ['Deze persoon heeft nog een lopende aanmelding.'] }),
    );
    api.erasePerson.mockResolvedValueOnce(anne({ anonymized_at: '2026-12-12T09:00:00+01:00' }));
    const wrapper = mount(PersonPrivacy, { props: { person: anne() }, attachTo: document.body });
    expect(wrapper.find('input[type="checkbox"]').exists()).toBe(false);

    await wrapper.get('input[type="text"]').setValue('WISSEN');
    await wrapper.get('form').trigger('submit');
    await flushPromises();
    expect(wrapper.text()).toContain('Deze persoon heeft nog een lopende aanmelding.');

    await wrapper.get('input[type="checkbox"]').setValue(true);
    await wrapper.get('form').trigger('submit');
    await flushPromises();
    expect(api.erasePerson).toHaveBeenLastCalledWith(ANNE_ID, { confirmation: 'WISSEN', ongoing: true });
  });

  it('shows an erased person without the form', () => {
    const wrapper = mount(PersonPrivacy, { props: { person: anne({ anonymized_at: '2026-12-12T09:00:00+01:00' }) } });
    expect(wrapper.text()).toContain('Deze persoon is gewist.');
    expect(wrapper.find('form').exists()).toBe(false);
  });
});
