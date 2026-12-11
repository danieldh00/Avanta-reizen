import { describe, expect, it } from 'vitest';
import { can, PERMISSIONS, visibleNav, type GuardedNavGroup } from '@/permissions';

const OFFICE = { permissions: ['reizen', 'berichten'] };

describe('permissions', () => {
  it('lists every right once', () => {
    expect(new Set(PERMISSIONS).size).toBe(PERMISSIONS.length);
    expect(PERMISSIONS).toHaveLength(18);
  });

  it('checks a right against the session user', () => {
    expect(can(OFFICE, 'reizen')).toBe(true);
    expect(can(OFFICE, 'systeem')).toBe(false);
    expect(can(null, 'reizen')).toBe(false);
  });

  it('leaves out links without the right and groups that end up empty', () => {
    const groups: GuardedNavGroup[] = [
      { items: [{ label: 'Overzicht', to: '/app', icon: 'home' }] },
      {
        title: 'Reizen',
        items: [
          { label: 'Reizen', to: '/app/reizen', icon: 'location', permission: 'reizen' },
          { label: 'Betalingen', to: '/app/betalingen', icon: 'euro', permission: 'betalingen' },
        ],
      },
      {
        title: 'Beheer',
        items: [{ label: 'Instellingen', to: '/app/beheer', icon: 'settings', permission: 'systeem' }],
      },
    ];

    const visible = visibleNav(groups, OFFICE);

    expect(visible.map((group) => group.title)).toEqual([undefined, 'Reizen']);
    expect(visible[1]?.items.map((item) => item.label)).toEqual(['Reizen']);
    expect(visibleNav(groups, null).map((group) => group.items.length)).toEqual([1]);
  });
});
