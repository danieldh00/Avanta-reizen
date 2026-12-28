<?php

/*
| The daily back-up runs in its own container (ops/backup). It writes the outcome of the last back-up (backup.json) and
| of the last restore test (restore-test.json) to a shared directory, read-only for the application. Empty: there is no
| back-up service in this environment (local development) and the monitoring skips the check.
*/

return [
    'status_dir' => env('BACKUP_STATUS_DIR', ''),
    // Same value as the back-up container uses; a restore test that is overdue by this interval is a warning.
    'restore_test_every_days' => (int) env('RESTORE_TEST_EVERY_DAYS', 7),
];
