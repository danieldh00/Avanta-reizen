import { ApiError } from '@/api/errors';
import { useSubmit, type Submit } from './useSubmit';

/** Shown while the concept is saved: the question to log in again, if any, is in the tab of the CRM. */
const WAITING = 'Het voorbeeld wordt klaargezet. Duurt het lang? Kijk dan in het tabblad van het CRM.';
const BLOCKED = 'De browser hield het nieuwe tabblad tegen. Sta pop-ups toe voor dit adres en probeer het opnieuw.';

/**
 * The button "Voorbeeld": opens a tab with the address that `prepare` gives (which saves the concept first). The tab
 * opens at once, still empty, because a browser only allows that during the click itself.
 */
export function usePreview(prepare: () => Promise<string | undefined>): Submit<void> {
  return useSubmit(async () => {
    const tab = window.open('', '_blank');
    if (tab === null) throw new ApiError(0, BLOCKED);
    tab.opener = null;
    tab.document.title = 'Voorbeeld';
    tab.document.body.textContent = WAITING;
    try {
      const path = await prepare();
      if (path === undefined) tab.close();
      else tab.location.replace(path);
    } catch (caught) {
      tab.close();
      throw caught;
    }
  });
}
