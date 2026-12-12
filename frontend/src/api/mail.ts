import { z } from 'zod';
import { api } from './http';

/**
 * Instellingen > E-mail: the test mail (right "systeem"). It goes out at once with the saved settings; a server that
 * refuses comes back as an ApiValidationError with Dutch advice as its message.
 */

const testMailSchema = z.object({ message: z.string() });

/** Send a test mail to the given address, or to the user's own address when it is empty. */
export async function sendTestMail(to: string): Promise<string> {
  const body = to.trim() === '' ? {} : { to: to.trim() };
  return (await api.request('/api/e-mail/testmail', { method: 'POST', body, schema: testMailSchema })).message;
}
