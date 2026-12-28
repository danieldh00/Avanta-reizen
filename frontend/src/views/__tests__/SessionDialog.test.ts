import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { ApiError, ApiValidationError } from '@/api/errors';
import { expectNoAxeViolations } from '@/components/__tests__/axe';
import { answerLogin, askLogin, loginQuestion } from '@/relogin';
import NotFoundView from '../NotFoundView.vue';
import SessionDialog from '../SessionDialog.vue';

const login = vi.hoisted(() => vi.fn());
const completeLogin = vi.hoisted(() => vi.fn());
const refreshSession = vi.hoisted(() => vi.fn());
vi.mock('@/api/auth', () => ({ login, logout: vi.fn() }));
vi.mock('@/api/two-factor', () => ({ completeLogin }));
const readSession = vi.hoisted(() => vi.fn());
vi.mock('@/session', () => ({ refreshSession, readSession }));

const EMAIL = 'kantoor@example.com';
const open = async () => {
  const wrapper = mount(SessionDialog, { props: { email: EMAIL }, attachTo: document.body });
  const answer = askLogin(true);
  await flushPromises();
  return { wrapper, answer };
};

describe('SessionDialog', () => {
  afterEach(() => {
    vi.resetAllMocks();
    answerLogin(true);
    document.body.innerHTML = '';
  });

  it('logs in again as the same user, with the second step, and lets the waiting requests go on', async () => {
    const { wrapper, answer } = await open();
    const second = askLogin(false);
    expect(wrapper.find('input[type="email"]').exists()).toBe(false);
    await expectNoAxeViolations(wrapper);

    login.mockRejectedValueOnce(new ApiValidationError('Ongeldig', { email: ['Deze gegevens kloppen niet.'] }));
    await wrapper.get('input[type="password"]').setValue('fout');
    await wrapper.get('form').trigger('submit');
    await flushPromises();
    expect(wrapper.text()).toContain('Deze gegevens kloppen niet.');

    login.mockResolvedValueOnce(true);
    await wrapper.get('form').trigger('submit');
    await flushPromises();
    expect(login).toHaveBeenLastCalledWith(expect.objectContaining({ email: EMAIL }));
    await wrapper.get('input').setValue('123456');
    await wrapper.get('form').trigger('submit');
    await flushPromises();
    expect(completeLogin).toHaveBeenCalledWith({ code: '123456' });
    expect(refreshSession).toHaveBeenCalledOnce();
    await expect(Promise.all([answer, second])).resolves.toEqual([true, true]);
    expect(wrapper.find('dialog[open]').exists()).toBe(false);
  });

  it('does not send the waiting request as someone else who logged in in another tab', async () => {
    const { wrapper } = await open();
    login.mockRejectedValue(new ApiError(409, 'Je bent al ingelogd.'));
    readSession.mockResolvedValueOnce({ name: 'Anna Beheer', email: 'anna@example.com' });
    await wrapper.get('form').trigger('submit');
    await flushPromises();
    expect(wrapper.text()).toContain('al ingelogd als Anna Beheer');
    expect(refreshSession).not.toHaveBeenCalled();
    expect(loginQuestion.value).toBe(true);

    readSession.mockResolvedValueOnce({ name: 'Kantoor', email: EMAIL });
    await wrapper.get('form').trigger('submit');
    await flushPromises();
    expect(refreshSession).toHaveBeenCalledOnce();
    expect(loginQuestion.value).toBe(false);
  });

  it('leaves the screen alone after "Later" and only asks again for an action of the user', async () => {
    const { wrapper, answer } = await open();
    await wrapper
      .findAll('button')
      .find((button) => button.text() === 'Later')
      ?.trigger('click');
    await expect(answer).resolves.toBe(false);
    await expect(askLogin(false)).resolves.toBe(false);
    expect(loginQuestion.value).toBe(false);
    void askLogin(true);
    expect(loginQuestion.value).toBe(true);
  });
});

describe('NotFoundView', () => {
  it('says that the page does not exist and points to the overview', () => {
    const wrapper = mount(NotFoundView, { global: { stubs: { RouterLink: { template: '<a><slot /></a>' } } } });
    expect(wrapper.text()).toContain('Deze pagina bestaat niet');
    expect(wrapper.text()).toContain('Naar het overzicht');
  });
});
