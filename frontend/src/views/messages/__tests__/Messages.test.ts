import type * as MessagesApi from '@/api/messages';
import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter, type Router } from 'vue-router';
import { messageResponseSchema, type ContactMessage, type MessageSummary } from '@/api/messages';
import { ApiError } from '@/api/errors';
import { expectNoAxeViolations } from '@/components/__tests__/axe';
import MessagePanel from '../MessagePanel.vue';
import MessagesView from '../MessagesView.vue';

const api = vi.hoisted(() => ({
  listMessages: vi.fn(),
  getMessage: vi.fn(),
  handleMessage: vi.fn(),
  reopenMessage: vi.fn(),
  deleteMessage: vi.fn(),
}));
vi.mock('@/api/messages', async (original) => ({ ...(await original<typeof MessagesApi>()), ...api }));

// Test data from the shared example answer (contracts/messages.show.json).
const example = messageResponseSchema.parse(
  JSON.parse(
    readFileSync(join(import.meta.dirname, '..', '..', '..', '..', '..', 'contracts', 'messages.show.json'), 'utf8'),
  ) as unknown,
).data;

const message = (overrides: Partial<ContactMessage> = {}): ContactMessage => ({
  ...structuredClone(example),
  ...overrides,
});
const fresh = () =>
  message({ status: 'nieuw', status_label: 'Nieuw', handled_at: null, handled_by_name: null, note: '' });
const summary = (overrides: Partial<MessageSummary> = {}): MessageSummary => {
  const { id, name, email, subject, status, status_label, created_at, trip } = message();
  return { id, name, email, subject, status, status_label, created_at, trip, ...overrides };
};
const page = (items: MessageSummary[]) => ({
  items,
  page: 1,
  pages: 1,
  total: items.length,
  counts: [
    { value: 'nieuw', label: 'Nieuw', total: 1 },
    { value: 'afgehandeld', label: 'Afgehandeld', total: 1 },
  ],
});

async function mountView(path = '/app/berichten'): Promise<{ wrapper: ReturnType<typeof mount>; router: Router }> {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/app/berichten/:id?', component: MessagesView }],
  });
  await router.push(path);
  await router.isReady();
  const wrapper = mount({ template: '<RouterView />' }, { global: { plugins: [router] }, attachTo: document.body });
  await flushPromises();
  return { wrapper, router };
}

const button = (wrapper: ReturnType<typeof mount>, text: string) =>
  wrapper.findAll('button').find((candidate) => candidate.text().startsWith(text));

describe('MessagesView', () => {
  afterEach(() => {
    vi.resetAllMocks();
    vi.useRealTimers();
    document.body.innerHTML = '';
  });

  it('shows the new messages first and passes axe', async () => {
    api.listMessages.mockResolvedValue(page([summary({ subject: '', trip: null })]));
    const { wrapper } = await mountView();

    expect(api.listMessages).toHaveBeenCalledWith({ status: 'nieuw', search: '', page: 1 });
    expect(wrapper.text()).toContain('Voorbeeld Afzender');
    expect(wrapper.text()).toContain('(geen onderwerp)');
    await expectNoAxeViolations(wrapper);

    await button(wrapper, 'Alle')?.trigger('click');
    await flushPromises();
    expect(api.listMessages).toHaveBeenLastCalledWith({ status: '', search: '', page: 1 });
  });

  it('searches after a pause and opens a message in the panel', async () => {
    vi.useFakeTimers();
    api.listMessages.mockResolvedValue(page([summary()]));
    api.getMessage.mockResolvedValue(message());
    const { wrapper, router } = await mountView();

    await wrapper.find('input[type="search"]').setValue('plek');
    vi.advanceTimersByTime(300);
    await flushPromises();
    expect(api.listMessages).toHaveBeenLastCalledWith({ status: 'nieuw', search: 'plek', page: 1 });

    vi.useRealTimers();
    await wrapper.findAll('tbody tr')[0]?.trigger('click');
    await flushPromises();
    expect(router.currentRoute.value.path).toBe(`/app/berichten/${example.id}`);
    expect(wrapper.text()).toContain('Is er nog plek op deze reis?');
  });

  it('goes back to the list after deleting', async () => {
    api.listMessages.mockResolvedValue(page([summary()]));
    api.getMessage.mockResolvedValue(message());
    const { wrapper, router } = await mountView(`/app/berichten/${example.id}`);

    wrapper.findComponent(MessagePanel).vm.$emit('deleted');
    await flushPromises();
    expect(router.currentRoute.value.path).toBe('/app/berichten');
    expect(api.listMessages).toHaveBeenCalledTimes(2);
  });
});

describe('MessagePanel', () => {
  afterEach(() => {
    vi.resetAllMocks();
    document.body.innerHTML = '';
  });

  it('handles a new message with a note', async () => {
    api.getMessage.mockResolvedValue(fresh());
    api.handleMessage.mockResolvedValue(message());
    const wrapper = mount(MessagePanel, { props: { id: example.id }, attachTo: document.body });
    await flushPromises();
    await expectNoAxeViolations(wrapper);

    await wrapper.find('textarea').setValue('Gebeld en uitgelegd.');
    await wrapper.find('form').trigger('submit');
    await flushPromises();
    expect(api.handleMessage).toHaveBeenCalledWith(example.id, 'Gebeld en uitgelegd.');
    expect(wrapper.emitted('changed')).toHaveLength(1);
    expect(wrapper.text()).toContain('door Voorbeeld Kantoor');
    expect(button(wrapper, 'Weer openen')).toBeDefined();
  });

  it('shows a refusal when someone else was first', async () => {
    api.getMessage.mockResolvedValue(fresh());
    api.handleMessage.mockRejectedValue(new ApiError(409, 'Dit bericht is intussen al afgehandeld.'));
    const wrapper = mount(MessagePanel, { props: { id: example.id }, attachTo: document.body });
    await flushPromises();

    await wrapper.find('form').trigger('submit');
    await flushPromises();
    expect(wrapper.text()).toContain('Dit bericht is intussen al afgehandeld.');
    expect(wrapper.emitted('changed')).toBeUndefined();
  });

  it('reopens a handled message and deletes after confirming', async () => {
    api.getMessage.mockResolvedValue(message({ trip: null, phone: '' }));
    api.reopenMessage.mockResolvedValue(fresh());
    api.deleteMessage.mockResolvedValue(undefined);
    const wrapper = mount(MessagePanel, { props: { id: example.id }, attachTo: document.body });
    await flushPromises();

    await button(wrapper, 'Weer openen')?.trigger('click');
    await flushPromises();
    expect(api.reopenMessage).toHaveBeenCalledWith(example.id);
    expect(wrapper.find('form').exists()).toBe(true);

    await button(wrapper, 'Verwijderen')?.trigger('click');
    await flushPromises();
    const confirm = wrapper.findAll('dialog button').find((candidate) => candidate.text() === 'Verwijderen');
    await confirm?.trigger('click');
    await flushPromises();
    expect(api.deleteMessage).toHaveBeenCalledWith(example.id);
    expect(wrapper.emitted('deleted')).toHaveLength(1);
  });

  it('shows an error when the message cannot be loaded', async () => {
    api.getMessage.mockRejectedValueOnce(new ApiError(404, 'Niet gevonden')).mockResolvedValueOnce(fresh());
    const wrapper = mount(MessagePanel, { props: { id: example.id }, attachTo: document.body });
    await flushPromises();
    expect(wrapper.text()).toContain('Niet gevonden');
    await button(wrapper, 'Opnieuw')?.trigger('click');
    await flushPromises();
    expect(wrapper.text()).toContain('Voorbeeld Afzender');
  });
});
