import { afterEach, describe, expect, it, vi } from 'vitest';
import { api } from '../http';
import { getSettingGroups, getSettingSection, saveSettingSection } from '../settings';

const SECTION = {
  group: { id: 'organisatie', title: 'Organisatie' },
  section: { id: 'contact', label: 'Contact', intro: '' },
  fields: [],
};

describe('settings api', () => {
  afterEach(() => {
    vi.restoreAllMocks();
  });

  it('reads the groups and unwraps the list', async () => {
    const groups = [{ id: 'organisatie', title: 'Organisatie', sections: [{ id: 'contact', label: 'Contact' }] }];
    const request = vi.spyOn(api, 'request').mockResolvedValueOnce({ groups });

    expect(await getSettingGroups()).toEqual(groups);
    expect(request).toHaveBeenCalledWith('/api/instellingen', expect.anything());
  });

  it('reads one section with escaped slugs', async () => {
    const request = vi.spyOn(api, 'request').mockResolvedValueOnce(SECTION);

    await getSettingSection('organisatie', 'contact/../x');

    expect(request).toHaveBeenCalledWith('/api/instellingen/organisatie/contact%2F..%2Fx', expect.anything());
  });

  it('patches values and only sends clear when there is something to clear', async () => {
    const request = vi.spyOn(api, 'request').mockResolvedValue(SECTION);

    await saveSettingSection('organisatie', 'contact', { org_city: 'Goes' });
    await saveSettingSection('organisatie', 'contact', {}, ['mail_password']);

    expect(request).toHaveBeenNthCalledWith(
      1,
      '/api/instellingen/organisatie/contact',
      expect.objectContaining({ method: 'PATCH', body: { values: { org_city: 'Goes' } } }),
    );
    expect(request).toHaveBeenNthCalledWith(
      2,
      '/api/instellingen/organisatie/contact',
      expect.objectContaining({ body: { values: {}, clear: ['mail_password'] } }),
    );
  });
});
