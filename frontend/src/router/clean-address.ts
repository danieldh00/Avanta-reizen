/**
 * Takes the query and hash (the token of an e-mail link) out of the address bar and the history. The router keeps the
 * full address in the history state too and writes it back on the next navigation, so that copy is cleaned as well.
 */
export function cleanAddress(): void {
  const path = window.location.pathname;
  const state: unknown = window.history.state;
  window.history.replaceState(
    typeof state === 'object' && state !== null ? { ...state, current: path } : state,
    '',
    path,
  );
}
