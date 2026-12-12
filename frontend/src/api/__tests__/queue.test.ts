import { afterEach, describe, expect, it, vi } from 'vitest';
import { api } from '../http';
import { forgetFailedJob, getQueue, retryFailedJob } from '../queue';
import { sendTestMail } from '../mail';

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

  it('sends a test mail to the given address, or without one to the own address', async () => {
    const request = vi.spyOn(api, 'request').mockResolvedValue({ message: 'Verstuurd.' });
    await expect(sendTestMail(' kim@example.com ')).resolves.toBe('Verstuurd.');
    await sendTestMail('  ');
    expect(request).toHaveBeenNthCalledWith(
      1,
      '/api/e-mail/testmail',
      expect.objectContaining({ method: 'POST', body: { to: 'kim@example.com' } }),
    );
    expect(request).toHaveBeenNthCalledWith(2, '/api/e-mail/testmail', expect.objectContaining({ body: {} }));
  });
});
