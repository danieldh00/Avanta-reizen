import { readonly, ref } from 'vue';

export interface Toast {
  id: number;
  message: string;
  tone: 'success' | 'error';
}

/**
 * Short messages after an action ("Reis opgeslagen"), shown by ToastHost in the AppShell. Module state on purpose: one
 * queue for the whole SPA, without a store library.
 */
const toasts = ref<Toast[]>([]);
let nextId = 1;

/** Remove one toast, for example when the person closes it. */
export function dismissToast(id: number): void {
  toasts.value = toasts.value.filter((toast) => toast.id !== id);
}

/** Show a toast; it disappears after `durationMs` (errors stay until closed). */
export function showToast(message: string, tone: Toast['tone'] = 'success', durationMs = 5000): number {
  const id = nextId++;
  toasts.value = [...toasts.value, { id, message, tone }];
  if (tone === 'success') {
    setTimeout(() => {
      dismissToast(id);
    }, durationMs);
  }
  return id;
}

/** The current toasts, read-only. */
export const activeToasts = readonly(toasts);
