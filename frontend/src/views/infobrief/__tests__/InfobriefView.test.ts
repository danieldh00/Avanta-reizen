import type * as InfobriefApi from '@/api/infobrief';
import { formatDate } from '@/components';
import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import InfobriefView from '../InfobriefView.vue';

const api = vi.hoisted(() => ({
  listInfobriefs: vi.fn(),
  getInfobrief: vi.fn(),
  listInfobriefTrips: vi.fn(),
  createInfobrief: vi.fn(),
  saveInfobrief: vi.fn(),
  deleteInfobrief: vi.fn(),
  sendInfobriefTest: vi.fn(),
  sendInfobrief: vi.fn(),
  retryInfobrief: vi.fn(),
}));
vi.mock('@/api/infobrief', async (original) => ({ ...(await original<typeof InfobriefApi>()), ...api }));

const ID = '01a26938-0000-7000-8000-000000000010';
const TRIP_ID = '01a26938-0000-7000-8000-000000000002';
const COUNTS = { sent: 0, waiting: 0, failed: 0, uncertain: 0, skipped: 0 };
const SUMMARY = {
  id: ID,
  trip_id: TRIP_ID,
  trip_title: 'Noorwegen',
  trip_code: 'NO27',
  departure_date: '2027-07-01',
  title: 'Praktische informatie',
  status: 'concept',
  status_label: 'Concept',
  counts: COUNTS,
  send_started_at: null,
  send_finished_at: null,
  updated_at: '2027-06-01T10:00:00+00:00',
};
const DRAFT = {
  ...SUMMARY,
  subject: 'Praktische informatie',
  body_html: '<p>Neem een slaapzak mee.</p>',
  include_new: false,
  include_guardians: true,
  too_many: false,
  recipient_counts: { total: 2, participants: 1, guardians: 1, skipped: 1 },
  recipients: [
    {
      name: 'Anne de Vries',
      role: 'deelnemer',
      status: 'wachtrij',
      status_label: 'In de wachtrij',
      note: '',
      sent_at: null,
    },
    {
      name: 'Piet Zonder',
      role: 'deelnemer',
      status: 'overgeslagen',
      status_label: 'Overgeslagen',
      note: 'geen e-mailadres',
      sent_at: null,
    },
  ],
};
const SENT = {
  ...DRAFT,
  status: 'verzonden',
  status_label: 'Verzonden',
  counts: { ...COUNTS, sent: 1, failed: 1 },
  recipient_counts: null,
};

async function open(path: string) {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/app/infobrief/:id?', component: InfobriefView }],
  });
  await router.push(path);
  const wrapper = mount(InfobriefView, { global: { plugins: [router] } });
  await flushPromises();
  return { wrapper, router };
}

describe('InfobriefView', () => {
  afterEach(() => {
    vi.resetAllMocks();
  });

  it('lists the infobrieven with a warning for what failed', async () => {
    api.listInfobriefs.mockResolvedValue({
      items: [
        SUMMARY,
        {
          ...SUMMARY,
          id: '01a26938-0000-7000-8000-000000000011',
          status: 'verzonden',
          status_label: 'Verzonden',
          counts: { ...COUNTS, sent: 3, failed: 1 },
        },
      ],
    });
    const { wrapper } = await open('/app/infobrief');

    expect(wrapper.text()).toContain('Praktische informatie');
    expect(wrapper.text()).toContain(`Noorwegen · ${formatDate('2027-07-01')}`);
    expect(wrapper.text()).toContain('1 niet gelukt');
  });

  it('shows a draft with the recipients, saves it and asks before sending', async () => {
    api.listInfobriefs.mockResolvedValue({ items: [SUMMARY] });
    api.getInfobrief.mockResolvedValue(DRAFT);
    api.saveInfobrief.mockResolvedValue({ ...DRAFT, subject: 'Nieuw onderwerp' });
    api.sendInfobrief.mockResolvedValue('De infobrief wordt verstuurd.');
    const { wrapper } = await open(`/app/infobrief/${ID}`);

    expect(wrapper.text()).toContain('2 mails: 1 naar deelnemers, 1 naar ouders of voogden. 1 overgeslagen.');
    expect(wrapper.text()).toContain('geen e-mailadres');
    const send = wrapper.findAll('button').find((button) => button.text() === 'Versturen');
    expect(send?.attributes('disabled')).toBeUndefined();

    await wrapper.find('input[type="text"]').setValue('Nieuw onderwerp');
    expect(
      wrapper
        .findAll('button')
        .find((button) => button.text() === 'Versturen')
        ?.attributes('disabled'),
    ).toBeDefined();
    await wrapper.find('form#infobrief-form').trigger('submit');
    await flushPromises();
    expect(api.saveInfobrief).toHaveBeenCalledWith(
      ID,
      expect.objectContaining({ subject: 'Nieuw onderwerp', include_guardians: true }),
    );

    api.getInfobrief.mockResolvedValue({ ...SENT });
    await wrapper
      .findAll('button')
      .find((button) => button.text() === 'Versturen')
      ?.trigger('click');
    await flushPromises();
    expect(wrapper.text()).toContain('De infobrief gaat naar 2 adressen');
    expect(api.sendInfobrief).not.toHaveBeenCalled();
    await wrapper
      .findAll('button')
      .find((button) => button.text() === 'Versturen' && button.element.closest('dialog'))
      ?.trigger('click');
    await flushPromises();
    expect(api.sendInfobrief).toHaveBeenCalledWith(ID);
  });

  it('saves a changed draft first and then sends the test mail', async () => {
    api.listInfobriefs.mockResolvedValue({ items: [SUMMARY] });
    api.getInfobrief.mockResolvedValue(DRAFT);
    api.sendInfobriefTest.mockResolvedValue('Testmail verstuurd.');
    const { wrapper } = await open(`/app/infobrief/${ID}`);
    const test = async () => {
      await wrapper
        .findAll('button')
        .find((button) => /testmail/i.test(button.text()))
        ?.trigger('click');
      await flushPromises();
    };

    await wrapper.find('input[type="text"]').setValue('Nieuw onderwerp');
    api.saveInfobrief.mockRejectedValueOnce(new Error('offline'));
    await test();
    expect(api.sendInfobriefTest).not.toHaveBeenCalled();

    api.saveInfobrief.mockResolvedValueOnce({ ...DRAFT, subject: 'Nieuw onderwerp' });
    await test();
    expect(api.sendInfobriefTest).toHaveBeenCalledWith(ID);
  });

  it('cannot send a draft without recipients', async () => {
    api.listInfobriefs.mockResolvedValue({ items: [SUMMARY] });
    api.getInfobrief.mockResolvedValue({
      ...DRAFT,
      recipient_counts: { total: 0, participants: 0, guardians: 0, skipped: 1 },
    });
    const { wrapper } = await open(`/app/infobrief/${ID}`);

    expect(
      wrapper
        .findAll('button')
        .find((button) => button.text() === 'Versturen')
        ?.attributes('disabled'),
    ).toBeDefined();
  });

  it('shows what was sent with the overview file and a retry', async () => {
    api.listInfobriefs.mockResolvedValue({ items: [{ ...SUMMARY, status: 'verzonden' }] });
    api.getInfobrief.mockResolvedValue(SENT);
    api.retryInfobrief.mockResolvedValue('1 mail(s) opnieuw in de wachtrij gezet.');
    const { wrapper } = await open(`/app/infobrief/${ID}`);

    expect(wrapper.find('form#infobrief-form').exists()).toBe(false);
    expect(wrapper.find(`a[href="/api/infobrieven/${ID}.xlsx"]`).exists()).toBe(true);
    await wrapper
      .findAll('button')
      .find((button) => button.text() === 'Opnieuw proberen')
      ?.trigger('click');
    await flushPromises();
    expect(api.retryInfobrief).toHaveBeenCalledWith(ID);
  });

  it('makes a new draft for a departure', async () => {
    api.listInfobriefs.mockResolvedValue({ items: [] });
    api.listInfobriefTrips.mockResolvedValue([
      { id: TRIP_ID, title: 'Noorwegen', code: null, departure_date: '2027-07-01' },
    ]);
    api.createInfobrief.mockResolvedValue(DRAFT);
    api.getInfobrief.mockResolvedValue(DRAFT);
    const { wrapper } = await open('/app/infobrief/nieuw');

    await wrapper.find('select').setValue(TRIP_ID);
    await wrapper.find('form#infobrief-new').trigger('submit');
    await flushPromises();
    expect(api.createInfobrief).toHaveBeenCalledWith({ trip_id: TRIP_ID, subject: '' });
  });
});
