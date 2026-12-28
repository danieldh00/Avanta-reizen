import { z } from 'zod/mini';
import { ApiContractError, ApiError, ApiValidationError } from './errors';
import { errorMessage } from './error-messages';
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

/**
 * What happens on a 401; `changesData` says whether the request saves something. Resolves to true when the user logged
 * in again and the request can be sent once more.
 */
type UnauthorizedHandler = (changesData: boolean) => Promise<boolean>;

let unauthorizedHandler: UnauthorizedHandler | undefined;

/** Register what happens on a 401 (set once by the router). */
export function onUnauthorized(handler: UnauthorizedHandler | undefined): void {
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

const NO_CONNECTION = 'Geen verbinding met de server. Controleer je internet en probeer het opnieuw.';

/** fetch rejects with a TypeError when there is no answer at all; an aborted request keeps its own error. */
async function answered(request: Promise<Response>): Promise<Response> {
  try {
    return await request;
  } catch (error) {
    throw error instanceof TypeError ? new ApiError(0, NO_CONNECTION) : error;
  }
}

async function refreshCsrfCookie(): Promise<void> {
  const headers = { Accept: 'application/json' };
  await answered(fetch('/sanctum/csrf-cookie', { credentials: 'same-origin', headers }));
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
  return answered(fetch(path, init));
}

/** A 419: the CSRF token belongs to an older session; fetch a new one and send the request again. */
async function sendWithNewToken(...request: Parameters<typeof send>): Promise<Response> {
  await refreshCsrfCookie();
  return send(...request);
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

async function failure(response: Response): Promise<ApiError> {
  const parsed = z.safeParse(laravelErrorSchema, await readJson(response));
  const message = errorMessage(response, parsed.success ? parsed.data.message : undefined);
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
  let response = await (prefetched ? answered(prefetched) : send(path, method, options.body, options.signal));
  if (response.status === 419) response = await sendWithNewToken(path, method, options.body, options.signal);
  if (response.status === 401 && options.handleUnauthorized !== false) {
    if ((await unauthorizedHandler?.(!SAFE_METHODS.has(method))) === true) {
      response = await send(path, method, options.body, options.signal);
    }
  }
  if (!response.ok) throw await failure(response);

  const parsed = z.safeParse(options.schema, response.status === 204 ? undefined : await readJson(response));
  if (!parsed.success) throw new ApiContractError(path, parsed.error.issues);
  return parsed.data;
}

export const api = { request };
