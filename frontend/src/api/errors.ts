import type { z } from 'zod/mini';

/** Any non-successful API answer that is not one of the more specific errors below. */
export class ApiError extends Error {
  readonly status: number;

  constructor(status: number, message: string) {
    super(message);
    this.name = 'ApiError';
    this.status = status;
  }
}

/** 422 from Laravel: per field the messages to show next to that field. */
export class ApiValidationError extends ApiError {
  readonly fieldErrors: Readonly<Record<string, string[]>>;

  constructor(message: string, fieldErrors: Record<string, string[]>) {
    super(422, message);
    this.name = 'ApiValidationError';
    this.fieldErrors = fieldErrors;
  }
}

/** The answer did not match its Zod schema: the API and the SPA disagree about the contract. */
export class ApiContractError extends Error {
  readonly path: string;
  readonly issues: readonly z.core.$ZodIssue[];

  constructor(path: string, issues: readonly z.core.$ZodIssue[]) {
    super(`Onverwacht antwoord van ${path}`);
    this.name = 'ApiContractError';
    this.path = path;
    this.issues = issues;
  }
}
