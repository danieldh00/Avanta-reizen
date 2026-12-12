import { describe, expect, it } from 'vitest';
import { bootShellKind, COMPACT_NAV_KEY } from '@/boot-shell';

function storage(value: string | null): Pick<Storage, 'getItem'> {
  return { getItem: (key) => (key === COMPACT_NAV_KEY ? value : null) };
}

describe('bootShellKind', () => {
  it('shows the CRM skeleton on /app paths, narrow when the user chose the narrow menu', () => {
    expect(bootShellKind('/app', storage(null))).toBe('crm');
    expect(bootShellKind('/app/deelnemers/', storage('0'))).toBe('crm');
    expect(bootShellKind('/app/gebruikers', storage('1'))).toBe('crm-compact');
  });

  it.each(['/inloggen', '/wachtwoord-vergeten', '/', '/application'])('shows nothing on %s', (path) => {
    expect(bootShellKind(path, storage('1'))).toBeUndefined();
  });

  it('falls back to the wide menu when storage is blocked', () => {
    const blocked: Pick<Storage, 'getItem'> = {
      getItem: () => {
        throw new Error('SecurityError');
      },
    };
    expect(bootShellKind('/app', blocked)).toBe('crm');
  });
});
