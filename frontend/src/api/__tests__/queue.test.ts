import { afterEach, describe, expect, it, vi } from 'vitest';
import { api } from '../http';
import { forgetFailedJob, getQueue, retryFailedJob } from '../queue';
import { sendTestMail } from '../mail';
import { getRetention, runRetention } from '../retention';

const ID = '0b5e8f1c-3c3a-4f7e-9a51-2c9d6f0e4b11';

describe('queue and mail api', () => {
  afterEach(() => {
    vi.restoreAllMocks();
  });

  it('reads the queue', async () => {
    const state = { waiting: 1, failed: 0, failed_jobs: [] };
    const request = vi.spyOn(api, 'request').mockResolvedValueOnce(state);
    await expect(getQueue()).resolves.toEqual(state);
    expect(request).toHaveBeenCalledWith('/api/wachtrij', expect.anything());
  });

  it('retries and removes a failed job', async () => {
    const request = vi.spyOn(api, 'request').mockResolvedValue(undefined);
    await retryFailedJob(ID);
    await forgetFailedJob(ID);
    expect(request).toHaveBeenCalledWith(
      `/api/wachtrij/mislukt/${ID}/opnieuw`,
      expect.objectContaining({ method: 'POST' }),
    );
    expect(request).toHaveBeenCalledWith(`/api/wachtrij/mislukt/${ID}`, expect.objectContaining({ method: 'DELETE' }));
  });

  it('sends a test mail without an address (always to the own address)', async () => {
    const request = vi.spyOn(api, 'request').mockResolvedValue({ message: 'Verstuurd.' });
    await expect(sendTestMail()).resolves.toBe('Verstuurd.');
    expect(request).toHaveBeenCalledWith('/api/e-mail/testmail', expect.objectContaining({ method: 'POST', body: {} }));
  });
});

describe('retention api', () => {
  afterEach(() => {
    vi.restoreAllMocks();
  });

  it('reads the overview and runs a round', async () => {
    const request = vi
      .spyOn(api, 'request')
      .mockResolvedValueOnce({ enabled: true, rules: [], runs: [] })
      .mockResolvedValueOnce({ run: { id: ID } });
    await expect(getRetention()).resolves.toEqual({ enabled: true, rules: [], runs: [] });
    await expect(runRetention()).resolves.toEqual({ id: ID });
    expect(request).toHaveBeenNthCalledWith(1, '/api/bewaartermijnen', expect.anything());
    expect(request).toHaveBeenNthCalledWith(
      2,
      '/api/bewaartermijnen/opschonen',
      expect.objectContaining({ method: 'POST' }),
    );
  });
});
