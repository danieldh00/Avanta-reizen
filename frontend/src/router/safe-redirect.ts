/**
 * A return path is only followed when it is a relative path on this origin: it starts with a single "/",
 * has no backslash, no scheme and no control characters. Anything else falls back to the start page.
 */
export function safeRedirect(value: unknown, fallback = '/'): string {
  if (typeof value !== 'string' || value.length > 2000) return fallback;
  if (!value.startsWith('/') || value.startsWith('//')) return fallback;
  // eslint-disable-next-line no-control-regex -- control characters are exactly what this check rejects
  if (/[\\\u0000-\u001f\u007f]/.test(value)) return fallback;
  try {
    const url = new URL(value, 'http://same-origin.invalid');
    return url.origin === 'http://same-origin.invalid' ? url.pathname + url.search + url.hash : fallback;
  } catch {
    return fallback;
  }
}
