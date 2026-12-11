import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import { ApiContractError, ApiError } from '@/api/errors';
import AppButton from '../AppButton.vue';
import EmptyState from '../EmptyState.vue';
import ErrorState from '../ErrorState.vue';
import ExportButton from '../ExportButton.vue';
import LoadingState from '../LoadingState.vue';
import NoticeMessage from '../NoticeMessage.vue';
import StatusBadge from '../StatusBadge.vue';
import { expectNoAxeViolations } from './axe';

describe('AppButton', () => {
  it('emits click and renders the variant and icon', async () => {
    const wrapper = mount(AppButton, {
      props: { variant: 'danger', icon: 'trash' },
      slots: { default: 'Verwijderen' },
    });
    await wrapper.trigger('click');
    expect(wrapper.emitted('click')).toHaveLength(1);
    expect(wrapper.classes()).toContain('app-button--danger');
    expect(wrapper.find('svg').exists()).toBe(true);
    await expectNoAxeViolations(wrapper);
  });

  it('is disabled and marked busy while busy', () => {
    const wrapper = mount(AppButton, { props: { busy: true, type: 'submit' }, slots: { default: 'Opslaan' } });
    expect(wrapper.attributes('disabled')).toBeDefined();
    expect(wrapper.attributes('aria-busy')).toBe('true');
    expect(wrapper.attributes('type')).toBe('submit');
  });

  it('keeps the text for screen readers when only the icon shows', async () => {
    const wrapper = mount(AppButton, { props: { icon: 'close', iconOnly: true }, slots: { default: 'Sluiten' } });
    expect(wrapper.find('.visually-hidden').text()).toBe('Sluiten');
    await expectNoAxeViolations(wrapper);
  });
});

describe('ExportButton', () => {
  it('links to an Excel export with download', async () => {
    const wrapper = mount(ExportButton, { props: { href: '/api/reizen/export.xlsx?status=komend' } });
    expect(wrapper.find('a').attributes()).toMatchObject({
      href: '/api/reizen/export.xlsx?status=komend',
      download: '',
    });
    expect(wrapper.text()).toBe('Excel (.xlsx)');
    await expectNoAxeViolations(wrapper);
  });

  it('renders nothing for a CSV or other link', () => {
    expect(
      mount(ExportButton, { props: { href: '/api/reizen/export.csv' } })
        .find('a')
        .exists(),
    ).toBe(false);
    expect(
      mount(ExportButton, { props: { href: '/api/reizen/export.xlsx.csv' } })
        .find('a')
        .exists(),
    ).toBe(false);
  });
});

describe('StatusBadge', () => {
  it('shows the text with the tone class', () => {
    const wrapper = mount(StatusBadge, { props: { tone: 'success' }, slots: { default: 'Betaald' } });
    expect(wrapper.text()).toBe('Betaald');
    expect(wrapper.classes()).toContain('status-badge--success');
    expect(mount(StatusBadge, { slots: { default: 'x' } }).classes()).toContain('status-badge--neutral');
  });
});

describe('NoticeMessage', () => {
  it('announces errors as alert and others as status', async () => {
    const error = mount(NoticeMessage, { props: { tone: 'error' }, slots: { default: 'Mislukt' } });
    expect(error.attributes('role')).toBe('alert');
    const info = mount(NoticeMessage, { slots: { default: 'Ter info' } });
    expect(info.attributes('role')).toBe('status');
    await expectNoAxeViolations(info);
  });

  it('can be dismissed', async () => {
    const wrapper = mount(NoticeMessage, {
      props: { tone: 'success', dismissible: true },
      slots: { default: 'Opgeslagen' },
    });
    await wrapper.find('button').trigger('click');
    expect(wrapper.emitted('dismiss')).toHaveLength(1);
    await expectNoAxeViolations(wrapper);
  });
});

describe('Empty, loading and error states', () => {
  it('shows the empty title and slot', async () => {
    const wrapper = mount(EmptyState, {
      props: { title: 'Nog geen reizen' },
      slots: { default: '<a href="#">Nieuwe reis</a>' },
    });
    expect(wrapper.text()).toContain('Nog geen reizen');
    expect(wrapper.find('a').exists()).toBe(true);
    expect(mount(EmptyState).text()).toBe('Niets gevonden');
    await expectNoAxeViolations(wrapper);
  });

  it('shows a loading status', async () => {
    const wrapper = mount(LoadingState);
    expect(wrapper.attributes('role')).toBe('status');
    expect(wrapper.text()).toBe('Laden…');
    await expectNoAxeViolations(wrapper);
  });

  it('shows the API message and offers a retry', async () => {
    const wrapper = mount(ErrorState, { props: { error: new ApiError(403, 'Geen toegang tot reizen') } });
    expect(wrapper.text()).toContain('Geen toegang tot reizen');
    await wrapper.find('button').trigger('click');
    expect(wrapper.emitted('retry')).toHaveLength(1);
    await expectNoAxeViolations(wrapper);
  });

  it('hides contract details and unknown errors', () => {
    const contract = mount(ErrorState, { props: { error: new ApiContractError('/api/reizen', []), noRetry: true } });
    expect(contract.text()).toContain('onverwachte vorm');
    expect(contract.text()).not.toContain('/api/reizen');
    expect(contract.find('button').exists()).toBe(false);
    expect(mount(ErrorState, { props: { error: new Error('boom') } }).text()).toContain(
      'Er ging iets mis bij het laden.',
    );
  });
});
