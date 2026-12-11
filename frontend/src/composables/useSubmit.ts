import { readonly, ref, type DeepReadonly, type Ref } from 'vue';
import { ApiError, ApiValidationError } from '@/api/errors';

export interface Submit<Result> {
  busy: DeepReadonly<Ref<boolean>>;
  error: DeepReadonly<Ref<string | null>>;
  fieldErrors: DeepReadonly<Ref<Record<string, string[]>>>;
  /** First message for one field, or undefined. */
  fieldError: (field: string) => string | undefined;
  /** Run the action; ignored while a previous run is busy. Returns the result, or undefined on failure. */
  submit: () => Promise<Result | undefined>;
}

const GENERIC_ERROR = 'Er ging iets mis. Probeer het opnieuw.';

/** Form submission state: busy flag, general error and per-field errors from a 422. */
export function useSubmit<Result>(action: () => Promise<Result>): Submit<Result> {
  const busy = ref(false);
  const error = ref<string | null>(null);
  const fieldErrors = ref<Record<string, string[]>>({});

  async function submit(): Promise<Result | undefined> {
    if (busy.value) return undefined;
    busy.value = true;
    error.value = null;
    fieldErrors.value = {};
    try {
      return await action();
    } catch (caught) {
      if (caught instanceof ApiValidationError) {
        fieldErrors.value = { ...caught.fieldErrors };
        error.value = caught.message;
      } else {
        error.value = caught instanceof ApiError ? caught.message : GENERIC_ERROR;
      }
      return undefined;
    } finally {
      busy.value = false;
    }
  }

  return {
    busy: readonly(busy),
    error: readonly(error),
    fieldErrors: readonly(fieldErrors),
    fieldError: (field) => fieldErrors.value[field]?.[0],
    submit,
  };
}
