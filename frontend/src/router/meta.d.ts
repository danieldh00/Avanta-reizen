import 'vue-router';
import type { Permission } from '@/permissions';

declare module 'vue-router' {
  interface RouteMeta {
    /** Reachable without logging in. Routes without this flag are private. */
    public?: boolean;
    /** Right needed to open the route; without it the user lands on the no-access screen. */
    permission?: Permission;
    /** Not for a user whose rights only cover their own trips (tour leader); the server refuses it too. */
    everywhere?: boolean;
    /** Name of the screen in the breadcrumb trail of the CRM shell. */
    title?: string;
    /** Traveller account screens (/account): 'private' needs a traveller session, 'guest' is for visitors only. */
    traveller?: 'private' | 'guest';
  }
}

export {};
