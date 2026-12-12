import { ref, type Ref } from 'vue';
import { getTravellerMe, type TravellerMe } from '@/api/traveller';

/**
 * The state of the traveller session (apart from the CRM session in `@/session`): loaded once when a screen needs it,
 * set again after logging in and cleared after logging out or a 401.
 */
const traveller: Ref<TravellerMe | null> = ref(null);
let loaded = false;

export function useTraveller(): Ref<TravellerMe | null> {
  return traveller;
}

/** The logged-in traveller, loaded on first use; null when not logged in. */
export async function ensureTraveller(): Promise<TravellerMe | null> {
  if (!loaded) {
    traveller.value = await getTravellerMe();
    loaded = true;
  }
  return traveller.value;
}

/** Forgets the state; the next `ensureTraveller` asks the server again. */
export function clearTraveller(): void {
  traveller.value = null;
  loaded = false;
}

/** Loads the state again (after logging in or a code check). */
export async function refreshTraveller(): Promise<TravellerMe | null> {
  clearTraveller();
  return ensureTraveller();
}

/**
 * Reads the token of an e-mail link from the address (`#<token>`) and removes it from the address bar and the history
 * at once, so it ends up in no copied link and no analytics. Empty when the link has no token.
 */
export function takeTokenFromHash(): string {
  const token = window.location.hash.replace(/^#/, '');
  if (token !== '')
    window.history.replaceState(window.history.state, '', window.location.pathname + window.location.search);
  return token;
}
