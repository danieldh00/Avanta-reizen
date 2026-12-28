import { describe, expect, it } from 'vitest';
import { errorMessage } from '../error-messages';

const answer = (status: number, headers: Record<string, string> = {}) => new Response(null, { status, headers });

describe('errorMessage', () => {
  it('keeps the Dutch message of the API', () => {
    const own = 'Er zijn het afgelopen uur al drie codes aangevraagd.';
    expect(errorMessage(answer(429), own)).toBe(own);
    expect(errorMessage(answer(502), 'Mollie is niet bereikbaar.')).toBe('Mollie is niet bereikbaar.');
  });

  it.each([
    [401, 'Unauthenticated.', 'Je sessie is verlopen'],
    [403, 'This action is unauthorized.', 'geen recht'],
    [404, 'No query results for model [App\\Domains\\Trips\\Trip] 1', 'Dit bestaat niet'],
    [404, 'The route api/x could not be found.', 'Dit bestaat niet'],
    [405, 'The GET method is not supported for route api/x.', 'Dit kan hier niet'],
    [413, undefined, 'te groot'],
    [419, 'CSRF token mismatch.', 'verlopen'],
    [500, 'Server Error', 'op de server'],
    [502, undefined, 'op de server'],
    [418, undefined, 'fout 418'],
  ])('replaces the default text of a %i', (status, message, expected) => {
    expect(errorMessage(answer(status), message)).toContain(expected);
  });

  it.each([
    [undefined, 'een minuut'],
    ['45', 'een minuut'],
    ['600', '10 minuten'],
    ['3600', 'een uur'],
    ['7000', '2 uur'],
  ])('says how long to wait (Retry-After %s)', (seconds, expected) => {
    const response = answer(429, seconds === undefined ? {} : { 'Retry-After': seconds });
    expect(errorMessage(response, 'Too Many Attempts.')).toContain(`Wacht ${expected} en`);
  });
});
