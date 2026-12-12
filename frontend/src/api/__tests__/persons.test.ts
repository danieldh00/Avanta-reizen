import { afterEach, describe, expect, it, vi } from 'vitest';
import { anne } from '@/views/persons/__tests__/fixtures';
import { api } from '../http';
import { getPerson, listPersons, revealBlock, updateBlock, updatePerson, withdrawConsent } from '../persons';

const ID = anne().id;

describe('persons api', () => {
  afterEach(() => {
    vi.restoreAllMocks();
  });

  it('lists with search, duplicate filter and page in the query', async () => {
    const page = { items: [], page: 2, pages: 2, total: 51, duplicates: 0 };
    const request = vi.spyOn(api, 'request').mockResolvedValue(page);
    await expect(listPersons({ search: 'de vries', duplicates: true, page: 2 })).resolves.toEqual(page);
    expect(request).toHaveBeenCalledWith('/api/deelnemers?pagina=2&zoek=de+vries&dubbel=1', expect.anything());
    await listPersons({ search: '', duplicates: false, page: 1 });
    expect(request).toHaveBeenLastCalledWith('/api/deelnemers?pagina=1', expect.anything());
  });

  it('reads and changes a person', async () => {
    const request = vi.spyOn(api, 'request').mockResolvedValue({ data: anne() });
    await expect(getPerson(ID)).resolves.toEqual(anne());
    expect(request).toHaveBeenLastCalledWith(`/api/deelnemers/${ID}`, expect.anything());

    const { gender, first_names, call_name, last_name, email, mobile, phone, street, postal_code, city, occupation } =
      anne();
    const fields = {
      gender,
      first_names,
      call_name,
      last_name,
      email,
      mobile,
      phone,
      street,
      postal_code,
      city,
      occupation,
    };
    await updatePerson(ID, fields);
    expect(request).toHaveBeenLastCalledWith(
      `/api/deelnemers/${ID}`,
      expect.objectContaining({ method: 'PATCH', body: fields }),
    );
  });

  it('reveals and changes a block, and withdraws a consent', async () => {
    const request = vi
      .spyOn(api, 'request')
      .mockResolvedValueOnce({ data: { slug: 'religie', fields: { church: 'PKN' } } })
      .mockResolvedValue({ data: anne() });

    await expect(revealBlock(ID, 'religie')).resolves.toEqual({ church: 'PKN' });
    expect(request).toHaveBeenLastCalledWith(
      `/api/deelnemers/${ID}/blokken/religie/inzien`,
      expect.objectContaining({ method: 'POST' }),
    );

    await updateBlock(ID, 'noodnummer', { emergency_phone: '0201234567' });
    expect(request).toHaveBeenLastCalledWith(
      `/api/deelnemers/${ID}/blokken/noodnummer`,
      expect.objectContaining({ method: 'PUT', body: { fields: { emergency_phone: '0201234567' } } }),
    );

    await withdrawConsent(ID, 'c0ffee00-0000-4000-8000-000000000000');
    expect(request).toHaveBeenLastCalledWith(
      `/api/deelnemers/${ID}/toestemmingen/c0ffee00-0000-4000-8000-000000000000/intrekken`,
      expect.objectContaining({ method: 'POST' }),
    );
  });
});
