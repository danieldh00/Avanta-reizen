import 'vue-router';

declare module 'vue-router' {
  interface RouteMeta {
    /** Reachable without logging in. Routes without this flag are private. */
    public?: boolean;
  }
}

export {};
