/**
 * Typen voor de velden die de eigen middleware op een Express-verzoek zet. Alleen typen: dit bestand wordt niet
 * uitgevoerd en kent geen bouwstap; `npm run typecheck` leest het mee (zie `tsconfig.json`).
 *
 * `user`, `session` en `customer` staan als altijd aanwezig, omdat routes ze pas lezen achter de controle die ze
 * afdwingt (`requireLogin`/`requireRight` in `crm/auth.js`, de klantcontrole in `account/routes.js`). Zonder sessie
 * zet de middleware ze op null; code vóór die controle moet dat dus zelf nagaan (`if (req.user)`).
 */
export {};

declare global {
  namespace Express {
    interface Request {
      /** Ingelogde CRM-gebruiker (`crm/auth.js`, `loadSession`). */
      user: AvantaCrmUser;
      /** Sessie van de CRM-gebruiker: tokenhash, CSRF-token en de stand van de tweede stap. */
      session: AvantaCrmSession;
      /** Halve sessie: tweede stap nog nodig (`step` `code`) of 2FA nog instellen (`step` `setup`). */
      pending: AvantaPendingAccount | null;
      /** Ingelogde reiziger op `/account/` (`account/routes.js`, `loadCustomer`). */
      customer: AvantaCustomer;
    }
  }

  /** Een CRM-gebruiker zoals de sessie hem kent. */
  interface AvantaCrmUser {
    id: number;
    email: string;
    name: string;
    role: string;
    /** Tellers naast menu-items (`crm/menu-counters.js`), per sleutel. */
    counters?: Record<string, number>;
  }

  /** De sessie van een CRM-gebruiker. */
  interface AvantaCrmSession {
    tokenHash: string;
    mfaOk: boolean;
    setupOk: boolean;
    csrf: string;
  }

  /** Een CRM-gebruiker die de tweede stap nog moet doen of 2FA nog moet instellen. */
  interface AvantaPendingAccount extends AvantaCrmUser {
    step: 'code' | 'setup';
    setupOk: boolean;
    tokenHash: string;
    csrf: string;
  }

  /** Een ingelogde reiziger (account op de site). */
  interface AvantaCustomer {
    accountId: number;
    email: string;
    tokenHash: string;
    stepUp: boolean;
    csrf: string;
  }
}
