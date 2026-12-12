import { z } from 'zod/mini';
import { ApiContractError, ApiError, ApiValidationError } from './errors';
import { API_HEADERS, forgetPrefetched, takePrefetched } from './first-load-prefetch';

/**
 * The only place that calls fetch. Every request goes same-origin with the session cookie; mutating requests send
 * the XSRF-TOKEN cookie back as X-XSRF-TOKEN (Sanctum SPA mode). A 419 (expired CSRF token) refreshes the cookie
 * and retries once; a 401 calls the unauthorized handler (the router sends the user to the login screen).
 */

type Method = 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';

export interface RequestOptions<Schema extends z.core.$ZodType> {
  method?: Method;
  body?: unknown;
  schema: Schema;
  signal?: AbortSignal;
  /**
   * Call the unauthorized handler on a 401 (default true). The session check sets it to false: it runs inside the
   * router guard, which makes its own redirect with the right return path.
   */
  handleUnauthorized?: boolean;
}

const SAFE_METHODS: ReadonlySet<Method> = new Set(['GET']);
const CSRF_COOKIE = 'XSRF-TOKEN';

let unauthorizedHandler: (() => void) | undefined;

/** Register what happens on a 401 (set once by the router). */
export function onUnauthorized(handler: (() => void) | undefined): void {
  unauthorizedHandler = handler;
}

/** Read a cookie value from document.cookie. */
export function readCookie(name: string): string | undefined {
  for (const part of document.cookie.split(';')) {
    const [key, ...rest] = part.trim().split('=');
    if (key === name) return decodeURIComponent(rest.join('='));
  }
  return undefined;
}

async function refreshCsrfCookie(): Promise<void> {
  await fetch('/sanctum/csrf-cookie', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
}

async function send(path: string, method: Method, body: unknown, signal: AbortSignal | undefined): Promise<Response> {
  const headers: Record<string, string> = { ...API_HEADERS };
  // A FormData body (file upload) sets its own multipart Content-Type with the boundary.
  const isForm = body instanceof FormData;
  if (body !== undefined && !isForm) headers['Content-Type'] = 'application/json';
  if (!SAFE_METHODS.has(method)) {
    if (readCookie(CSRF_COOKIE) === undefined) await refreshCsrfCookie();
    const token = readCookie(CSRF_COOKIE);
    if (token !== undefined) headers['X-XSRF-TOKEN'] = token;
  }
  const init: RequestInit = { method, headers, credentials: 'same-origin' };
  if (body !== undefined) init.body = isForm ? body : JSON.stringify(body);
  if (signal !== undefined) init.signal = signal;
  return fetch(path, init);
}

const laravelErrorSchema = z.object({
  message: z.optional(z.string()),
  errors: z.optional(z.record(z.string(), z.array(z.string()))),
});

async function readJson(response: Response): Promise<unknown> {
  const text = await response.text();
  if (text === '') return undefined;
  try {
    return JSON.parse(text) as unknown;
  } catch {
    return undefined;
  }
}

const TOO_MANY_REQUESTS = 'Te veel pogingen. Wacht een minuut en probeer het opnieuw.';

async function failure(response: Response): Promise<ApiError> {
  // The rate limiter answers in English without a field; the SPA shows its own Dutch sentence.
  if (response.status === 429) return new ApiError(429, TOO_MANY_REQUESTS);
  const parsed = z.safeParse(laravelErrorSchema, await readJson(response));
  const message =
    parsed.success && parsed.data.message !== undefined ? parsed.data.message : `Fout ${String(response.status)}`;
  if (response.status === 422) {
    return new ApiValidationError(message, parsed.success ? (parsed.data.errors ?? {}) : {});
  }
  return new ApiError(response.status, message);
}

/** Send a request and return the answer validated by its Zod schema. */
export async function request<Schema extends z.core.$ZodType>(
  path: string,
  options: RequestOptions<Schema>,
): Promise<z.infer<Schema>> {
  const method = options.method ?? 'GET';
  // A GET of the first screen may already be on its way (api/first-load-prefetch.ts); every other step is the same.
  // Any other method (logging in, saving) can change what a GET answers, so it drops every answer not yet taken: after
  // logging in, the screen must not get the 401 that was started while the visitor was still logged out.
  if (method !== 'GET') forgetPrefetched();
  const prefetched = method === 'GET' ? takePrefetched(path, performance.now()) : undefined;
  let response = await (prefetched ?? send(path, method, options.body, options.signal));
  if (response.status === 419) {
    await refreshCsrfCookie();
    response = await send(path, method, options.body, options.signal);
  }
  if (response.status === 401 && options.handleUnauthorized !== false) unauthorizedHandler?.();
  if (!response.ok) throw await failure(response);

  const parsed = z.safeParse(options.schema, response.status === 204 ? undefined : await readJson(response));
  if (!parsed.success) throw new ApiContractError(path, parsed.error.issues);
  return parsed.data;
}

export const api = { request };
