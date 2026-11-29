// @ts-check
/**
 * Gedeelde hulp voor opgevangen fouten. Met `useUnknownInCatchVariables` (strenge typecontrole) is de variabele in een
 * `catch` van het type `unknown`; `asError` maakt daar één keer een fout van met de velden die de app leest (code van
 * Node of PostgreSQL, HTTP-status, …), zodat niet elke module zelf hoeft te raden wat er gegooid is.
 */

/**
 * Een fout zoals de app hem leest: een gewone `Error` met de velden die Node, PostgreSQL, nodemailer of een eigen
 * module erop kunnen zetten.
 * @typedef {Error & {
 *   code?: string,
 *   status?: number,
 *   constraint?: string,
 *   detail?: string,
 *   command?: string,
 *   response?: string,
 * }} AppError
 */

/**
 * Geeft een opgevangen waarde terug als fout. Een `Error` (ook een subklasse) blijft hetzelfde object, met al zijn
 * velden; iets anders (een tekst, een getal, `null`) wordt een nieuwe `Error` met die waarde als melding.
 * @param {unknown} caught Wat in een `catch` binnenkwam.
 * @returns {AppError} De fout.
 */
function asError(caught) {
  if (caught instanceof Error) return caught;
  return new Error(String(caught));
}

module.exports = { asError };
