// @ts-check
/**
 * Netjes stoppen: Docker stuurt bij elke update en herstart een SIGTERM. De server neemt dan geen nieuwe verzoeken meer
 * aan, maakt de lopende af en schrijft weg wat nog in het geheugen staat (logboek, tellers van doorverwijzingen).
 */

/** Zoveel ms na het signaal stopt het proces hoe dan ook; Docker breekt na tien seconden zelf af. */
const SHUTDOWN_LIMIT_MS = 8000;

/**
 * Maakt de functie die het proces netjes stopt. Een tweede signaal tijdens het stoppen doet niets.
 * @param {{server: {close: (done: () => void) => any}, finish: Array<() => Promise<any>>, exit?: (code: number) => void,
 *   limitMs?: number}} options De webserver, wat er na het laatste verzoek nog moet gebeuren (in volgorde; een fout in
 *   één stap houdt de rest niet tegen) en, voor tests, het afsluiten zelf en de tijdslimiet.
 * @returns {() => Promise<void>} Stopt het proces.
 */
function createShutdown({ server, finish, exit = process.exit, limitMs = SHUTDOWN_LIMIT_MS }) {
  let stopping = false;
  return async () => {
    if (stopping) return;
    stopping = true;
    const limit = setTimeout(() => exit(0), limitMs);
    await new Promise((resolve) => { server.close(() => resolve(undefined)); });
    for (const step of finish) {
      try {
        await step();
      } catch (error) {
        process.stderr.write(`Afsluiten: een stap is mislukt (${error instanceof Error ? error.message : 'onbekend'})\n`);
      }
    }
    clearTimeout(limit);
    exit(0);
  };
}

module.exports = { createShutdown };
