import { z } from 'zod/mini';
import { api } from './http';

/**
 * Instellingen > E-mail: the test mail (right "systeem"). It goes out at once with the saved settings; a server that
 * refuses comes back as an ApiValidationError with Dutch advice as its message.
 */

const testMailSchema = z.object({ message: z.string() });

/** Send a test mail to the user's own address; the server never mails another address. */
export async function sendTestMail(): Promise<string> {
  return (await api.request('/api/e-mail/testmail', { method: 'POST', body: {}, schema: testMailSchema })).message;
}
