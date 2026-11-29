// @ts-check
/**
 * Datums en tijden in Nederlandse tijd, op één plek: de tijdzone, "vandaag" in JavaScript en in SQL, en de opmaak van
 * een tijdstip voor schermen en exports. Alle tijden die een gebruiker ziet zijn in Europe/Amsterdam.
 */

/** De tijdzone van alle getoonde tijden. */
const TIME_ZONE = 'Europe/Amsterdam';

/** Vandaag in Nederland, als datum volgens de database (voor in een query; vaste tekst, geen invoer). */
const TODAY_SQL = `(now() AT TIME ZONE '${TIME_ZONE}')::date`;

/**
 * De datum van een tijdstip in Nederland.
 * @param {(Date|string|number)} [value] Tijdstip (standaard nu).
 * @returns {string} Datum als `jjjj-mm-dd`.
 */
function localDay(value = new Date()) {
  return new Date(value).toLocaleDateString('sv-SE', { timeZone: TIME_ZONE });
}

/**
 * Een tijdstip in Nederlandse tijd als `dd-mm-jjjj uu:mm`.
 * @param {(Date|string|number)} value Tijdstip.
 * @param {{seconds?: boolean}} [options] `seconds`: ook de seconden tonen.
 * @returns {string} Tekst zoals `toLocaleString('nl-NL')` hem geeft (met een komma tussen datum en tijd).
 */
function localDateTime(value, options = {}) {
  return new Date(value).toLocaleString('nl-NL', {
    timeZone: TIME_ZONE, day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit',
    ...(options.seconds ? { second: '2-digit' } : {}),
  });
}

/**
 * Een tijdstip in Nederlandse tijd in de volledige standaardopmaak (`d-m-jjjj, uu:mm:ss`), voor exports.
 * @param {(Date|string|number)} value Tijdstip.
 * @returns {string} Tekst.
 */
function localTimestamp(value) {
  return new Date(value).toLocaleString('nl-NL', { timeZone: TIME_ZONE });
}

module.exports = { TIME_ZONE, TODAY_SQL, localDay, localDateTime, localTimestamp };
