import { afterEach, describe, expect, it, vi } from 'vitest';
import { api } from '../http';
import { getLogBook, getSystem, runChecks, sendTestAlert } from '../monitoring';

describe('monitoring api', () => {
  afterEach(() => {
    vi.restoreAllMocks();
  });

  it('reads the system state and runs a round', async () => {
    const request = vi.spyOn(api, 'request').mockResolvedValue({});
    await getSystem();
    await runChecks();
    expect(request).toHaveBeenNthCalledWith(1, '/api/systeem', expect.anything());
    expect(request).toHaveBeenNthCalledWith(2, '/api/systeem/bewaking', expect.objectContaining({ method: 'POST' }));
  });

  it('sends a test alert and gives its outcome', async () => {
    const request = vi.spyOn(api, 'request').mockResolvedValue({ message: 'Testmelding: mail gelukt.' });
    await expect(sendTestAlert()).resolves.toBe('Testmelding: mail gelukt.');
    expect(request).toHaveBeenCalledWith('/api/systeem/testmelding', expect.objectContaining({ method: 'POST' }));
  });

  it('reads a page of the log book with level, page and a trimmed search', async () => {
    const request = vi.spyOn(api, 'request').mockResolvedValue({});
    await getLogBook({ level: 'waarschuwing', search: '  ' }, 1);
    await getLogBook({ level: 'fout', search: ' mail ' }, 3);
    expect(request).toHaveBeenNthCalledWith(1, '/api/logboek?niveau=waarschuwing&pagina=1', expect.anything());
    expect(request).toHaveBeenNthCalledWith(2, '/api/logboek?niveau=fout&pagina=3&zoek=mail', expect.anything());
  });
});
