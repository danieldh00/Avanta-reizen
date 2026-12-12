import { afterEach, describe, expect, it, vi } from 'vitest';
import { anne } from '@/views/persons/__tests__/fixtures';
import { api } from '../http';
import {
  erasePerson,
  getMergePreview,
  getPerson,
  inspectionUrl,
  listPersons,
  markNotDuplicate,
  mergePersons,
  revealBlock,
  updateBlock,
  updatePerson,
  withdrawConsent,
} from '../persons';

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

  it('merges, removes the marking and erases with the right paths', async () => {
    const request = vi.spyOn(api, 'request').mockResolvedValue({ data: anne() });
    await mergePersons(ID, { with: ID, fields: { city: 'remove' }, blocks: { gezondheid: 'fill' } });
    expect(request).toHaveBeenLastCalledWith(
      `/api/deelnemers/${ID}/samenvoegen`,
      expect.objectContaining({
        method: 'POST',
        body: { with: ID, fields: { city: 'remove' }, blocks: { gezondheid: 'fill' } },
      }),
    );
    await markNotDuplicate(ID);
    expect(request).toHaveBeenLastCalledWith(
      `/api/deelnemers/${ID}/niet-dubbel`,
      expect.objectContaining({ method: 'POST' }),
    );
    await erasePerson(ID, { confirmation: 'WISSEN', ongoing: false });
    expect(request).toHaveBeenLastCalledWith(
      `/api/deelnemers/${ID}/wissen`,
      expect.objectContaining({ method: 'POST', body: { confirmation: 'WISSEN', ongoing: false } }),
    );
    expect(inspectionUrl(ID)).toBe(`/api/deelnemers/${ID}/inzage.xlsx`);
  });

  it('reads the merge preview', async () => {
    const side = { id: ID, name: 'Anne', created_at: '2026-12-01T09:00:00+01:00', consents: 0 };
    const preview = { original: side, duplicate: side, fields: [], blocks: [] };
    const request = vi.spyOn(api, 'request').mockResolvedValue({ data: preview });
    await expect(getMergePreview(ID)).resolves.toEqual(preview);
    expect(request).toHaveBeenLastCalledWith(`/api/deelnemers/${ID}/samenvoegen`, expect.anything());
  });
});
