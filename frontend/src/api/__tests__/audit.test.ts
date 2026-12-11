import { afterEach, describe, expect, it, vi } from 'vitest';
import { auditChoices, auditExportUrl, auditQuery, EMPTY_AUDIT_FILTER, listAudit } from '../audit';
import { api } from '../http';

const PAGE = { items: [], page: 1, pages: 1, page_size: 50, total: 0 };

describe('audit api', () => {
  afterEach(() => {
    vi.restoreAllMocks();
  });

  it('leaves empty filters and the first page out of the query', () => {
    expect(auditQuery(EMPTY_AUDIT_FILTER, 1)).toBe('');
    expect(auditQuery({ ...EMPTY_AUDIT_FILTER, search: '  ' })).toBe('');
  });

  it('maps every filter to its Dutch parameter', () => {
    const filter = {
      search: ' blok ',
      user: 'systeem',
      action: 'user.blocked',
      subject: 'App\\Domains\\Identity\\User',
      from: '2026-12-01',
      to: '2026-12-02',
    };
    expect(auditQuery(filter, 3)).toBe(
      'zoek=blok&gebruiker=systeem&actie=user.blocked&soort=App%5CDomains%5CIdentity%5CUser&van=2026-12-01&tot=2026-12-02&pagina=3',
    );
  });

  it('lists a page with the filters', async () => {
    const request = vi.spyOn(api, 'request').mockResolvedValueOnce(PAGE);
    await expect(listAudit({ ...EMPTY_AUDIT_FILTER, action: 'auth.login' }, 2)).resolves.toEqual(PAGE);
    expect(request).toHaveBeenCalledWith('/api/auditlog?actie=auth.login&pagina=2', expect.anything());
  });

  it('lists without a query string when nothing is filtered', async () => {
    const request = vi.spyOn(api, 'request').mockResolvedValueOnce(PAGE);
    await listAudit(EMPTY_AUDIT_FILTER, 1);
    expect(request).toHaveBeenCalledWith('/api/auditlog', expect.anything());
  });

  it('loads the choices of the filters', async () => {
    const choices = { users: [], actions: [{ value: 'auth.login', label: 'Ingelogd' }], subjects: [] };
    const request = vi.spyOn(api, 'request').mockResolvedValueOnce(choices);
    await expect(auditChoices()).resolves.toEqual(choices);
    expect(request).toHaveBeenCalledWith('/api/auditlog/keuzes', expect.anything());
  });

  it('builds the Excel address with the same filters and never a page', () => {
    expect(auditExportUrl(EMPTY_AUDIT_FILTER)).toBe('/api/auditlog.xlsx');
    expect(auditExportUrl({ ...EMPTY_AUDIT_FILTER, user: 'systeem' })).toBe('/api/auditlog.xlsx?gebruiker=systeem');
  });
});
