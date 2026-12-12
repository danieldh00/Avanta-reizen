import { describe, expect, it, vi } from 'vitest';
import type { RouteLocationNormalized } from 'vue-router';
import { preloadRouteComponents } from '../preload';

function routeWith(...components: unknown[]): RouteLocationNormalized {
  return {
    matched: components.map((component) => ({ components: { default: component } })),
  } as unknown as RouteLocationNormalized;
}

describe('preloadRouteComponents', () => {
  it('starts every lazy screen of the route and never blocks the navigation', () => {
    const shell = vi.fn(() => Promise.resolve({}));
    const screen = vi.fn(() => Promise.resolve({}));

    expect(preloadRouteComponents(routeWith(shell, screen))).toBe(true);

    expect(shell).toHaveBeenCalledOnce();
    expect(screen).toHaveBeenCalledOnce();
  });

  it('leaves loaded components and functional components alone', () => {
    const functional = Object.assign(vi.fn(), { props: ['x'] });
    const compiled = Object.assign(vi.fn(), { __vccOpts: {} });
    const named = Object.assign(vi.fn(), { displayName: 'X' });

    preloadRouteComponents(routeWith({ template: '<p/>' }, functional, compiled, named));

    expect(functional).not.toHaveBeenCalled();
    expect(compiled).not.toHaveBeenCalled();
    expect(named).not.toHaveBeenCalled();
  });

  it('ignores a failed download (vue-router loads it again and reports the error)', async () => {
    const failing = vi.fn(() => Promise.reject(new Error('chunk weg')));

    expect(preloadRouteComponents(routeWith(failing))).toBe(true);
    await Promise.resolve();
    expect(failing).toHaveBeenCalledOnce();
  });

  it('handles a record without components', () => {
    const route = { matched: [{ components: null }] } as unknown as RouteLocationNormalized;
    expect(preloadRouteComponents(route)).toBe(true);
  });
});
