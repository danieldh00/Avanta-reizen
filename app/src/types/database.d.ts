/**
 * Typen voor de database van `database/db.js`, zodat elke module dezelfde vorm gebruikt in plaats van
 * `{query: Function}`. Alleen typen: dit bestand wordt niet uitgevoerd (zie `tsconfig.json`).
 */
export {};

declare global {
  /** Eén query met gebonden parameters (`$1`, `$2`, ...); geeft de rijen terug. */
  type AvantaQuery = (sql: string, params?: unknown[]) => Promise<any[]>;

  /** Een verbinding binnen een transactie (of de database zelf): alleen `query`. */
  interface AvantaDbClient {
    query: AvantaQuery;
  }

  /** De database van de app (`createDatabase`). */
  interface AvantaDb extends AvantaDbClient {
    /** Voert het werk uit in één transactie; bij een fout wordt alles teruggedraaid. */
    transaction<T>(work: (client: AvantaDbClient) => Promise<T>): Promise<T>;
    /** Voert de migraties uit die nog niet gedraaid zijn. */
    migrate(): Promise<number[]>;
    /** Sluit de pool. */
    close(): Promise<void>;
    /** De onderliggende pool van `pg`. */
    pool: import('pg').Pool;
  }
}
