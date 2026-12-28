<?php

namespace App\Domains\Import;

/**
 * What the import does with one record of the old site; the value is the column of the report.
 */
enum ImportOutcome: string
{
    /** No row here yet: it is made. */
    case Created = 'nieuw';

    /** The row is as the import left it (or was seeded) and the old site says something else now: it is written. */
    case Updated = 'bijwerken';

    /** Nothing changed on the old site since the last run. */
    case Unchanged = 'bestaat al';

    /** Changed in the CRM: left alone, with a warning when the old site changed too. */
    case Kept = 'aangepast in CRM';

    /** Made in the CRM on the same address: only the old id is noted, the content is left alone. */
    case Linked = 'alleen gekoppeld';

    /** Deleted in the CRM after an earlier run: it does not come back. */
    case Deleted = 'verwijderd in CRM';

    /** Whether the content of the row is written. */
    public function writes(): bool
    {
        return $this === self::Created || $this === self::Updated;
    }
}
