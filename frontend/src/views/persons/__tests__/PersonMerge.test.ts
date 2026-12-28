import type * as PersonsApi from '@/api/persons';
import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { ApiError } from '@/api/errors';
import { expectNoAxeViolations } from '@/components/__tests__/axe';
import PersonMerge from '../PersonMerge.vue';
import { ANNE_ID, anne } from './fixtures';

const api = vi.hoisted(() => ({ getMergePreview: vi.fn(), mergePersons: vi.fn(), markNotDuplicate: vi.fn() }));
vi.mock('@/api/persons', async (original) => ({ ...(await original<typeof PersonsApi>()), ...api }));

const ORIGINAL_ID = '7f1e2d3c-4b5a-4968-8776-655443322110';
const DUPLICATE = anne({ duplicate_of: ORIGINAL_ID });

function preview() {
  return {
    original: { id: ORIGINAL_ID, name: 'Anne de Vries', created_at: '2026-11-01T09:00:00+01:00', consents: 1 },
    duplicate: { id: ANNE_ID, name: 'Anne de Vries', created_at: '2026-12-01T09:00:00+01:00', consents: 2 },
    fields: [
      { name: 'city', original: 'Zwolle', duplicate: 'Kampen' },
      { name: 'phone', original: '', duplicate: '0381234567' },
      { name: 'email', original: 'anne@example.com', duplicate: 'ANNE@example.com' },
    ],
    blocks: [
      {
        slug: 'gezondheid',
        label: 'Bijzonderheden (gezondheid)',
        original_filled: false,
        duplicate_filled: true,
        differs: false,
        consent_ended: false,
        can_choose: true,
      },
      {
        slug: 'religie',
        label: 'Kerkgenootschap',
        original_filled: false,
        duplicate_filled: true,
        differs: false,
        consent_ended: false,
        can_choose: false,
      },
      {
        slug: 'noodnummer',
        label: 'Noodnummer',
        original_filled: true,
        duplicate_filled: false,
        differs: false,
        consent_ended: false,
        can_choose: true,
      },
    ],
    unreadable: false,
    same_trips: [],
  };
}

async function mountMerge() {
  const wrapper = mount(PersonMerge, {
    props: { person: DUPLICATE },
    attachTo: document.body,
    global: { stubs: { RouterLink: { props: ['to'], template: '<a :href="to"><slot /></a>' } } },
  });
  await flushPromises();
  return wrapper;
}

function button(wrapper: ReturnType<typeof mount>, text: string) {
  const found = wrapper.findAll('button').find((candidate) => candidate.text() === text);
  if (!found) throw new Error(`no button ${text}`);
  return found;
}

describe('PersonMerge', () => {
  afterEach(() => {
    vi.resetAllMocks();
    document.body.innerHTML = '';
  });

  it('asks only for differing fields and filled blocks, with sensible defaults', async () => {
    api.getMergePreview.mockResolvedValueOnce(preview());
    const wrapper = await mountMerge();
    await expectNoAxeViolations(wrapper);

    const legends = wrapper.findAll('legend').map((legend) => legend.text());
    expect(legends).toEqual(['Woonplaats', 'Telefoon', 'Bijzonderheden (gezondheid) (blijft: leeg)']);
    expect(wrapper.text()).toContain(
      'Kerkgenootschap: zonder recht op deze gegevens worden alleen lege velden aangevuld.',
    );
    const checked = wrapper.findAll<HTMLInputElement>('input:checked').map((input) => input.element.value);
    // City keeps the value of the person that stays; the empty phone takes the duplicate's; blocks are filled.
    expect(checked).toEqual(['keep', 'remove', 'fill']);
  });

  it('merges after confirmation with the chosen values', async () => {
    api.getMergePreview.mockResolvedValueOnce(preview());
    const kept = anne({ id: ORIGINAL_ID, city: 'Kampen' });
    api.mergePersons.mockResolvedValueOnce(kept);
    const wrapper = await mountMerge();

    await wrapper.findAll<HTMLInputElement>('input[value="remove"]')[0]?.setValue(true);
    await button(wrapper, 'Samenvoegen').trigger('click');
    const confirm = wrapper.findAll('dialog button').find((candidate) => candidate.text() === 'Samenvoegen');
    await confirm?.trigger('click');
    await flushPromises();

    expect(api.mergePersons).toHaveBeenCalledWith(ANNE_ID, {
      with: ORIGINAL_ID,
      fields: { city: 'remove', phone: 'remove', email: 'keep' },
      blocks: { gezondheid: 'fill', religie: 'fill', noodnummer: 'fill' },
    });
    expect(wrapper.emitted('merged')).toEqual([[kept]]);
  });

  it('shows a refused merge and removes the marking', async () => {
    api.getMergePreview.mockResolvedValueOnce(preview());
    api.mergePersons.mockRejectedValueOnce(new ApiError(409, 'De markering is intussen gewijzigd.'));
    api.markNotDuplicate.mockResolvedValueOnce(anne());
    const wrapper = await mountMerge();

    await button(wrapper, 'Samenvoegen').trigger('click');
    await wrapper
      .findAll('dialog button')
      .find((candidate) => candidate.text() === 'Samenvoegen')
      ?.trigger('click');
    await flushPromises();
    expect(wrapper.text()).toContain('De markering is intussen gewijzigd.');

    await button(wrapper, 'Geen dubbel').trigger('click');
    await flushPromises();
    expect(api.markNotDuplicate).toHaveBeenCalledWith(ANNE_ID);
    expect(wrapper.emitted('changed')).toEqual([[anne()]]);
  });

  it('has no default for a block that differs and waits for the choice', async () => {
    const data = preview();
    data.blocks = [
      {
        slug: 'identiteit',
        label: 'Identiteit en paspoort',
        original_filled: true,
        duplicate_filled: true,
        differs: true,
        consent_ended: false,
        can_choose: true,
      },
    ];
    api.getMergePreview.mockResolvedValueOnce(data);
    api.mergePersons.mockResolvedValueOnce(anne({ id: ORIGINAL_ID }));
    const wrapper = await mountMerge();

    expect(wrapper.text()).toContain('Identiteit en paspoort: verschilt, kies wat blijft');
    expect(button(wrapper, 'Samenvoegen').attributes('disabled')).toBeDefined();
    await expectNoAxeViolations(wrapper);
    await wrapper.findAll<HTMLInputElement>('#merge-blocks ~ fieldset input[value="remove"]')[0]?.setValue(true);
    await button(wrapper, 'Samenvoegen').trigger('click');
    await wrapper
      .findAll('dialog button')
      .find((candidate) => candidate.text() === 'Samenvoegen')
      ?.trigger('click');
    await flushPromises();
    expect(api.mergePersons.mock.calls[0]?.[1]).toMatchObject({ blocks: { identiteit: 'remove' } });
  });

  it('refuses without the right, leaves out withdrawn data and names a shared trip', async () => {
    const data = preview();
    data.blocks = data.blocks.map((block) => ({
      ...block,
      differs: block.slug === 'religie',
      consent_ended: block.slug === 'gezondheid',
    }));
    const booking = { id: '1c2d3e4f-5a6b-4c7d-8e9f-0a1b2c3d4e5f', reference: 'AV-2026-1A2B3C4D' };
    api.getMergePreview.mockResolvedValueOnce({
      ...data,
      same_trips: [{ title: 'Noorwegen', departure_date: '2027-07-01', bookings: [booking] }],
    });
    const wrapper = await mountMerge();

    expect(wrapper.text()).toContain('verschilt en je hebt geen recht op deze gegevens');
    expect(wrapper.text()).toContain('de toestemming is ingetrokken, deze gegevens worden gewist');
    expect(wrapper.text()).toContain('Beide deelnemers staan op Noorwegen');
    expect(wrapper.get(`a[href="/app/aanmeldingen/${booking.id}"]`).text()).toBe('AV-2026-1A2B3C4D');
    expect(button(wrapper, 'Samenvoegen').attributes('disabled')).toBeDefined();
  });

  it('blocks merging but not "Geen dubbel" when a block cannot be opened', async () => {
    api.getMergePreview.mockResolvedValue({ ...preview(), unreadable: true });
    api.markNotDuplicate.mockResolvedValue(anne());
    const wrapper = await mountMerge();
    expect(wrapper.text()).toContain('niet te openen');
    expect(button(wrapper, 'Samenvoegen').attributes('disabled')).toBeDefined();
    await button(wrapper, 'Geen dubbel').trigger('click');
    await flushPromises();
    expect(api.markNotDuplicate).toHaveBeenCalledWith(ANNE_ID);
    await expectNoAxeViolations(wrapper);
  });

  it('says when nothing differs and shows a load error', async () => {
    api.getMergePreview.mockResolvedValueOnce({ ...preview(), fields: [], blocks: [] });
    const wrapper = await mountMerge();
    expect(wrapper.text()).toContain('Alle gegevens zijn gelijk.');
    expect(wrapper.text()).toContain('Het dubbel heeft geen bijzondere gegevens.');

    api.getMergePreview.mockRejectedValueOnce(new ApiError(404, 'Deze deelnemer is geen mogelijk dubbel.'));
    const failed = await mountMerge();
    expect(failed.text()).toContain('Deze deelnemer is geen mogelijk dubbel.');
  });
});
