import type { RouteLocationNormalized, RouteRecordNormalized } from 'vue-router';

/** One component of a route record as vue-router stores it: a component or a lazy loader. */
type RecordComponent = NonNullable<RouteRecordNormalized['components']>[string];

/** A lazy route component (`() => import(...)`): a function that is not itself a (functional) Vue component. */
function isLazyLoader(component: RecordComponent): component is () => Promise<unknown> {
  return (
    typeof component === 'function' &&
    !('__vccOpts' in component) &&
    !('props' in component) &&
    !('displayName' in component)
  );
}

/**
 * Start downloading the code of every screen on the route before the guards run. vue-router only loads lazy
 * components after all beforeEach guards; the auth guard waits for GET /api/user, so without this the screen code
 * would only be requested once the session answer is in. The browser caches each module, so vue-router's own import
 * later gets the same module. A failed download is ignored here: vue-router loads it again and reports the error.
 */
export function preloadRouteComponents(to: RouteLocationNormalized): true {
  for (const record of to.matched) {
    for (const component of Object.values(record.components ?? {})) {
      if (isLazyLoader(component)) void component().catch(() => undefined);
    }
  }
  return true;
}
