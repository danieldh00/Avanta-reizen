<?php

/*
| Vault for special personal data (GDPR art. 9, identity documents): see docs/beveiliging/SLEUTELBELEID.md.
| The master key is 64 hex characters, from the environment variable or else from a secret file. Previous keys
| (comma separated, or one per line in the file) stay readable after a rotation until `vault:rotate` has sealed
| everything again with the current key.
*/

return [
    'key' => env('AVANTA_MASTER_KEY'),
    'key_file' => env('AVANTA_MASTER_KEY_FILE'),
    'previous_keys' => env('AVANTA_MASTER_KEY_PREVIOUS', ''),
    'previous_keys_file' => env('AVANTA_MASTER_KEY_PREVIOUS_FILE'),
];
