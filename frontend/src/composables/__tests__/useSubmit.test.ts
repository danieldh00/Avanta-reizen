import { describe, expect, it } from 'vitest';
import { ApiError, ApiValidationError } from '@/api/errors';
import { useSubmit } from '../useSubmit';

describe('useSubmit', () => {
  it('returns the result and resets the busy flag', async () => {
    const form = useSubmit(() => Promise.resolve(42));
    const pending = form.submit();
    expect(form.busy.value).toBe(true);
    await expect(pending).resolves.toBe(42);
    expect(form.busy.value).toBe(false);
    expect(form.error.value).toBeNull();
  });

  it('ignores a second submit while busy', async () => {
    let calls = 0;
    const form = useSubmit(async () => {
      calls += 1;
      await Promise.resolve();
      return calls;
    });
    const first = form.submit();
    await expect(form.submit()).resolves.toBeUndefined();
    await first;
    expect(calls).toBe(1);
  });

  it('shows field errors from a 422', async () => {
    const form = useSubmit(() =>
      Promise.reject(new ApiValidationError('Ongeldig.', { email: ['Verplicht.', 'Te kort.'] })),
    );
    await expect(form.submit()).resolves.toBeUndefined();
    expect(form.error.value).toBe('Ongeldig.');
    expect(form.fieldError('email')).toBe('Verplicht.');
    expect(form.fieldError('name')).toBeUndefined();
  });

  it('shows the API message for other API errors and a generic one otherwise', async () => {
    const apiFailure = useSubmit(() => Promise.reject(new ApiError(403, 'Geen toegang.')));
    await apiFailure.submit();
    expect(apiFailure.error.value).toBe('Geen toegang.');

    const unknownFailure = useSubmit(() => Promise.reject(new Error('boom')));
    await unknownFailure.submit();
    expect(unknownFailure.error.value).toBe('Er ging iets mis. Probeer het opnieuw.');
  });

  it('clears old field errors on the next submit', async () => {
    let fail = true;
    const form = useSubmit(() =>
      fail ? Promise.reject(new ApiValidationError('x', { a: ['b'] })) : Promise.resolve(1),
    );
    await form.submit();
    fail = false;
    await form.submit();
    expect(form.fieldErrors.value).toEqual({});
  });
});
