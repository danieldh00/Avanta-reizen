<?php

/*
 * Server tasks (Beheer > Servertaken): things that must happen on apps01 or the Proxmox host and that the automatic
 * update cannot do itself. A PR that needs one adds a line here with a new id, and a function `hosttask_<id>` plus the
 * id in HOST_TASK_IDS of deploy/apps01/servertaken.sh (tests/Feature/HostTasks checks both lists). An id never changes:
 * it is what the host script remembers as done. Until the old app is removed the same list is in
 * app/src/system/host-tasks.js.
 */
return [
    // Directory where the host script writes host-tasks.json (read only in the container); empty = not set up.
    'status_dir' => env('HOST_STATUS_DIR', ''),

    // The one fixed command for the Proxmox host (as root): the script pinned on the newest commit of main.
    'command' => "REF=$(curl -fsSL -H 'Accept: application/vnd.github.sha' https://api.github.com/repos/danieldh00/Avanta-reizen/commits/main)"
        ." && T=$(mktemp) && trap 'rm -f \"\$T\"' EXIT"
        .' && curl -fsSL "https://raw.githubusercontent.com/danieldh00/Avanta-reizen/$REF/deploy/apps01/servertaken.sh" -o "$T"'
        .' && TASKS_REF="$REF" bash "$T" openstaand',

    'tasks' => [
        [
            'id' => '001-updaten-vanuit-app-inrichten',
            'title' => 'Updaten vanuit de app controleren',
            'description' => 'Werkt de testomgeving bij naar de nieuwste versie en controleert dat de mappen en de systemd-units voor "Nu updaten" en de onderhoudsmodus bestaan. Normaal regelt de automatische update dit al zelf; deze taak is de controle daarop.',
            'added_at' => '2026-11-20',
        ],
        [
            'id' => '003-staging-verwijderen',
            'title' => 'Stagingomgeving verwijderen',
            'description' => 'De ombouw naar Vue is gestopt; de stagingomgeving die daarvoor naast de testomgeving stond, gaat weg: de timer en service voor het bijwerken, de containers, volumes en het image van staging en de map /opt/apps/avanta-staging (de buildcache ruimt de taak schijf op). De testomgeving zelf verandert niet. Op een server zonder staging doet de taak niets. Daarna nog met de hand: in Cloudflare de hostname van staging en de Access-applicatie van staging verwijderen.',
            'added_at' => '2026-11-25',
        ],
        [
            'id' => '004-testomgeving-overstappen',
            'title' => 'Testomgeving volledig op de nieuwe stack zetten',
            'description' => 'Zet de testomgeving in één keer over: de WordPress-import in de nieuwe database, alle gebruikers met hun wachtwoord en tweestapsverificatie en alle instellingen uit het oude CRM (eerst een droogloop met aantallen, dan echt), en daarna de publieke site op de API (de formulieren gaan mee). Werkt .env alleen bij als de controle na het omzetten slaagt, anders gaat alles terug. De productiesite is geen onderdeel. Daarna nog met de hand: inloggen met het oude wachtwoord en de herstelcodes van tweestapsverificatie opnieuw maken (die zijn niet over te zetten).',
            'added_at' => '2026-12-12',
        ],
    ],
];
