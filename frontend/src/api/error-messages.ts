/**
 * The Dutch sentence for a failed request. The API writes its own Dutch message where it has something to say; the
 * default texts of Laravel and nginx are English or technical and get a sentence per status here.
 */
const DEFAULT_TEXTS = [
  /^$/,
  /^Unauthenticated\.$/,
  /^This action is unauthorized\.$/,
  /^CSRF token mismatch\.$/,
  /^Too Many (Attempts|Requests)\.?$/i,
  /^(Server Error|Service Unavailable|Not Found|Forbidden|Unauthorized|Method Not Allowed|Payload Too Large)\.?$/i,
  /^The (route|POST data|[A-Z]+ method) /,
  /^No query results for model /,
];

const BY_STATUS: Readonly<Record<number, string>> = {
  401: 'Je sessie is verlopen. Log opnieuw in.',
  403: 'Je hebt geen recht om dit te doen of te bekijken.',
  404: 'Dit bestaat niet (meer).',
  405: 'Dit kan hier niet. Ververs de pagina en probeer het opnieuw.',
  413: 'Het bestand is te groot.',
  419: 'De pagina is verlopen. Ververs de pagina en probeer het opnieuw.',
};

const SERVER_ERROR = 'Er ging iets mis op de server. Probeer het over een paar minuten opnieuw.';

/** How long to wait, from the Retry-After header in seconds. */
function waitingTime(retryAfter: string | null): string {
  const seconds = Number(retryAfter ?? '');
  if (!Number.isFinite(seconds) || seconds <= 60) return 'een minuut';
  const minutes = Math.ceil(seconds / 60);
  if (minutes < 60) return `${String(minutes)} minuten`;
  return minutes === 60 ? 'een uur' : `${String(Math.ceil(minutes / 60))} uur`;
}

export function errorMessage(response: Response, fromApi: string | undefined): string {
  if (fromApi !== undefined && !DEFAULT_TEXTS.some((text) => text.test(fromApi))) return fromApi;
  if (response.status === 429) {
    return `Te veel pogingen. Wacht ${waitingTime(response.headers.get('Retry-After'))} en probeer het opnieuw.`;
  }
  if (response.status >= 500) return SERVER_ERROR;
  return BY_STATUS[response.status] ?? `Er ging iets mis (fout ${String(response.status)}). Probeer het opnieuw.`;
}
