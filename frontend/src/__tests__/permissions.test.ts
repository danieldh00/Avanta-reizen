import { describe, expect, it } from 'vitest';
import { buildNav, can, PERMISSIONS, visibleNav, type GuardedNavGroup } from '@/permissions';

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

  it('leaves out a screen over all trips for someone with rights on their own trips only', () => {
    const items = [{ label: 'Deelnemers', to: '/x', icon: 'users', permission: 'reizen', everywhere: true }] as const;
    expect(visibleNav([{ items }], OFFICE)).toHaveLength(1);
    expect(visibleNav([{ items }], { ...OFFICE, trip_scoped: true })).toHaveLength(0);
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

describe('buildNav', () => {
  it('merges the parts of the domains per group, top group first, then by order', () => {
    const groups = buildNav([
      {
        group: 'Beheer',
        order: 90,
        items: [{ label: 'Instellingen', to: '/app/beheer/instellingen', icon: 'settings' }],
      },
      { group: 'Reisaanbod', order: 10, items: [{ label: 'Reizen', to: '/app/reizen', icon: 'location' }] },
      { order: 0, items: [{ label: 'Overzicht', to: '/app', icon: 'home' }] },
      { group: 'Reisaanbod', order: 20, items: [{ label: 'Reisleiders', to: '/app/reisleiders', icon: 'user' }] },
      { group: 'Beheer', order: 95, items: [{ label: 'Logboek', to: '/app/beheer/logboek', icon: 'list' }] },
    ]);

    expect(groups.map((group) => group.title)).toEqual([undefined, 'Reisaanbod', 'Beheer']);
    expect(groups[1]?.items.map((item) => item.label)).toEqual(['Reizen', 'Reisleiders']);
    expect(groups[2]?.items.map((item) => item.label)).toEqual(['Instellingen', 'Logboek']);
  });

  it('sorts groups with the same order by name', () => {
    const groups = buildNav([
      { group: 'Mensen', order: 10, items: [{ label: 'B', to: '/b', icon: 'users' }] },
      { group: 'Inhoud', order: 10, items: [{ label: 'A', to: '/a', icon: 'list' }] },
    ]);
    expect(groups.map((group) => group.title)).toEqual(['Inhoud', 'Mensen']);
  });
});
