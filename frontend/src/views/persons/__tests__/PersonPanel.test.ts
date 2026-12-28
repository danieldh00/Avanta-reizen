import type * as PersonsApi from '@/api/persons';
import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { ApiValidationError } from '@/api/errors';
import { expectNoAxeViolations } from '@/components/__tests__/axe';
import PersonPanel from '../PersonPanel.vue';
import { ANNE_ID, anne, blockState } from './fixtures';

const api = vi.hoisted(() => ({
  getPerson: vi.fn(),
  updatePerson: vi.fn(),
  revealBlock: vi.fn(),
  updateBlock: vi.fn(),
  withdrawConsent: vi.fn(),
  recordConsent: vi.fn(),
}));
vi.mock('@/api/persons', async (original) => ({ ...(await original<typeof PersonsApi>()), ...api }));

type Wrapper = ReturnType<typeof mount>;

async function mountPanel(): Promise<Wrapper> {
  const wrapper = mount(PersonPanel, { props: { id: ANNE_ID }, attachTo: document.body });
  await flushPromises();
  return wrapper;
}

/** A button of the panel itself (not inside the confirmation dialog), by its text. */
function button(wrapper: Wrapper, text: string, index = 0) {
  const found = wrapper
    .findAll('button')
    .filter((candidate) => candidate.text().startsWith(text) && candidate.element.closest('dialog') === null)[index];
  if (!found) throw new Error(`no button ${text}`);
  return found;
}

async function openTab(wrapper: Wrapper, label: string): Promise<void> {
  await button(wrapper, label).trigger('click');
  await flushPromises();
}

describe('PersonPanel', () => {
  afterEach(() => {
    vi.resetAllMocks();
    document.body.innerHTML = '';
  });

  it('shows name, address and contact and saves changes', async () => {
    api.getPerson.mockResolvedValueOnce(anne());
    api.updatePerson.mockResolvedValueOnce(anne({ city: 'Ede' }));
    const wrapper = await mountPanel();
    expect(wrapper.text()).toContain('Anne de Vries');
    await expectNoAxeViolations(wrapper);

    const city = wrapper.findAll('input').find((input) => (input.element as HTMLInputElement).value === 'Zwolle');
    await city?.setValue('Ede');
    await button(wrapper, 'Opslaan').trigger('submit');
    await wrapper.get('form').trigger('submit');
    await flushPromises();

    expect(api.updatePerson).toHaveBeenCalledWith(
      ANNE_ID,
      expect.objectContaining({ city: 'Ede', last_name: 'de Vries' }),
    );
    expect(wrapper.emitted('changed')).toHaveLength(1);
  });

  it('shows field errors and is read-only without the right to change', async () => {
    api.getPerson.mockResolvedValueOnce(anne());
    api.updatePerson.mockRejectedValueOnce(
      new ApiValidationError('De gegevens kloppen niet.', { last_name: ['Achternaam is verplicht.'] }),
    );
    const wrapper = await mountPanel();
    await wrapper.get('form').trigger('submit');
    await flushPromises();
    expect(wrapper.text()).toContain('Achternaam is verplicht.');

    api.getPerson.mockResolvedValueOnce(anne({ can_edit: false, anonymized_at: '2026-12-02T09:00:00+01:00' }));
    const readOnly = await mountPanel();
    expect(readOnly.text()).toContain('Je kunt deze gegevens alleen inzien.');
    expect(readOnly.text()).toContain('Gewist');
    expect(readOnly.findAll('button').some((candidate) => candidate.text() === 'Opslaan')).toBe(false);
  });

  it('opens a block only on Toon, shows its values and hides them again', async () => {
    api.getPerson.mockResolvedValueOnce(anne());
    api.revealBlock.mockResolvedValueOnce({ birth_date: '2001-02-03', document_type: 'paspoort', nationality: '' });
    const wrapper = await mountPanel();
    await openTab(wrapper, 'Bijzondere gegevens');

    expect(wrapper.text()).toContain('Afgeschermd; inzien wordt vastgelegd');
    expect(wrapper.text()).toContain('Geen geldige toestemming: niet in te vullen');
    expect(wrapper.text()).toContain('Niet ingevuld');
    expect(api.revealBlock).not.toHaveBeenCalled();
    await expectNoAxeViolations(wrapper);

    await button(wrapper, 'Toon').trigger('click');
    await flushPromises();
    expect(api.revealBlock).toHaveBeenCalledWith(ANNE_ID, 'identiteit');
    expect(wrapper.text()).toContain('3 feb 2001');
    expect(wrapper.text()).toContain('Paspoort');
    expect(wrapper.text()).not.toContain('Nationaliteit');

    await button(wrapper, 'Verberg').trigger('click');
    expect(wrapper.text()).not.toContain('3 feb 2001');
  });

  it('edits an opened block and fills an empty one', async () => {
    api.getPerson.mockResolvedValueOnce(anne());
    api.revealBlock.mockResolvedValueOnce({ particulars: 'Astma' });
    api.updateBlock.mockResolvedValue(anne());
    const wrapper = await mountPanel();
    await openTab(wrapper, 'Bijzondere gegevens');

    // Health block: open, change, save.
    await button(wrapper, 'Toon', 1).trigger('click');
    await flushPromises();
    await button(wrapper, 'Wijzigen').trigger('click');
    await wrapper.get('textarea').setValue('Astma, inhalator mee');
    await button(wrapper, 'Opslaan').trigger('click');
    await flushPromises();
    expect(api.updateBlock).toHaveBeenCalledWith(ANNE_ID, 'gezondheid', { particulars: 'Astma, inhalator mee' });
    expect(wrapper.text()).toContain('Astma, inhalator mee');

    // Emergency block: empty, so Invullen without Toon.
    await button(wrapper, 'Invullen').trigger('click');
    const phone = wrapper.findAll('input').find((input) => input.attributes('type') === 'text');
    await phone?.setValue('0201234567');
    await button(wrapper, 'Opslaan').trigger('click');
    await flushPromises();
    expect(api.updateBlock).toHaveBeenLastCalledWith(ANNE_ID, 'noodnummer', { emergency_phone: '0201234567' });
  });

  it('shows block errors from the server', async () => {
    api.getPerson.mockResolvedValueOnce(anne({ blocks: [blockState('identiteit', 'Identiteit en paspoort')] }));
    api.updateBlock.mockRejectedValueOnce(
      new ApiValidationError('De gegevens kloppen niet.', { 'fields.birth_date': ['Geen geldige datum.'] }),
    );
    api.revealBlock.mockRejectedValueOnce(new Error('netwerk'));
    const wrapper = await mountPanel();
    await openTab(wrapper, 'Bijzondere gegevens');

    await button(wrapper, 'Invullen').trigger('click');
    await button(wrapper, 'Opslaan').trigger('click');
    await flushPromises();
    expect(wrapper.text()).toContain('Geen geldige datum.');
    await button(wrapper, 'Annuleren').trigger('click');
    expect(wrapper.text()).not.toContain('Geen geldige datum.');
  });

  it('withdraws an art. 9 consent after confirmation', async () => {
    api.getPerson.mockResolvedValueOnce(anne());
    api.withdrawConsent.mockResolvedValueOnce(
      anne({
        consents: anne().consents.map((consent) => ({
          ...consent,
          withdrawn_at: '2026-12-11T10:00:00+01:00',
          withdrawable: false,
        })),
      }),
    );
    const wrapper = await mountPanel();
    await openTab(wrapper, 'Toestemmingen');

    expect(wrapper.text()).toContain('Ouder of voogd');
    // Only the art. 9 consent can be withdrawn here, not the terms.
    const withdrawButtons = wrapper
      .findAll('button')
      .filter((candidate) => candidate.text() === 'Intrekken' && candidate.element.closest('dialog') === null);
    expect(withdrawButtons).toHaveLength(1);
    expect(withdrawButtons[0]?.element.closest('li')?.textContent).toContain('art. 9');
    await expectNoAxeViolations(wrapper);

    await button(wrapper, 'Intrekken').trigger('click');
    const confirm = wrapper.findAll('dialog button').find((candidate) => candidate.text() === 'Intrekken en wissen');
    await confirm?.trigger('click');
    await flushPromises();

    expect(api.withdrawConsent).toHaveBeenCalledWith(ANNE_ID, '5d6e7f80-1a2b-4c3d-8e9f-0a1b2c3d4e5f');
    expect(wrapper.text()).toContain('Ingetrokken');
    expect(wrapper.emitted('changed')).toHaveLength(1);
  });

  it('records a consent given later, only for a kind without a valid one', async () => {
    api.getPerson.mockResolvedValueOnce(anne());
    const consent = {
      id: '7f8091a2-3c4d-4e5f-8a1b-2c3d4e5f6071',
      kind: 'art9_religie',
      label: 'Kerkgenootschap vastleggen (art. 9)',
      given_by: 'deelnemer',
      given_via: 'telefoon',
      text_version: 'vastgelegd door kantoor',
      given_at: '2026-12-28T09:00:00+01:00',
      withdrawn_at: null,
      withdrawable: true,
    };
    const blocks = anne().blocks.map((block) => ({ ...block, consent_active: true }));
    api.recordConsent.mockRejectedValueOnce(
      new ApiValidationError('Controleer de velden.', { given_via: ['Kies hoe de toestemming is gegeven.'] }),
    );
    api.recordConsent.mockResolvedValueOnce(anne({ blocks, consents: [consent] }));
    const wrapper = await mountPanel();
    await openTab(wrapper, 'Toestemmingen');

    await button(wrapper, 'Toestemming vastleggen').trigger('click');
    await expectNoAxeViolations(wrapper);
    await wrapper.get('form').trigger('submit');
    await flushPromises();
    expect(wrapper.text()).toContain('Kies hoe de toestemming is gegeven.');
    await wrapper.get('form select').setValue('telefoon');
    await wrapper.get('form').trigger('submit');
    await flushPromises();

    expect(api.recordConsent).toHaveBeenLastCalledWith(
      ANNE_ID,
      expect.objectContaining({ kind: 'art9_religie', given_by: 'deelnemer', given_via: 'telefoon' }),
    );
    expect(wrapper.text()).toContain('telefonisch, vastgelegd door kantoor');
    expect(wrapper.text()).not.toContain('Toestemming vastleggen');
  });

  it('shows a load error', async () => {
    api.getPerson.mockRejectedValueOnce(new Error('netwerk'));
    const wrapper = await mountPanel();
    expect(wrapper.text()).toContain('Opnieuw proberen');
  });

  it('shows the tabs Dubbel and AVG only when they apply', async () => {
    api.getPerson.mockResolvedValueOnce(anne({ can_privacy: false }));
    const plain = await mountPanel();
    const labels = (wrapper: Wrapper) =>
      wrapper.findAll('[role="tab"]').map((tab) => tab.text().replace(/ \(\d+\)$/, ''));
    expect(labels(plain)).toEqual(['Gegevens', 'Bijzondere gegevens', 'Toestemmingen']);
    plain.unmount();

    api.getPerson.mockResolvedValueOnce(anne({ duplicate_of: '7f1e2d3c-4b5a-4968-8776-655443322110' }));
    const duplicate = await mountPanel();
    expect(labels(duplicate)).toEqual(['Gegevens', 'Bijzondere gegevens', 'Toestemmingen', 'Dubbel', 'AVG']);
    await openTab(duplicate, 'AVG');
    expect(duplicate.text()).toContain('Gegevens exporteren (.xlsx)');
  });
});
