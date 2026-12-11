<?php

// Validation messages for the rules the API uses. Rules without a line here fall back to English (fallback_locale);
// add a line when a form starts using a new rule.
return [
    'accepted' => ':Attribute moet worden geaccepteerd.',
    'array' => ':Attribute moet een lijst zijn.',
    'between' => [
        'numeric' => ':Attribute moet tussen :min en :max liggen.',
    ],
    'boolean' => ':Attribute moet ja of nee zijn.',
    'confirmed' => ':Attribute komt niet overeen met de bevestiging.',
    'current_password' => 'Het huidige wachtwoord klopt niet.',
    'date' => ':Attribute is geen geldige datum.',
    'different' => ':Attribute moet anders zijn dan het :other.',
    'email' => ':Attribute is geen geldig e-mailadres.',
    'exists' => 'De gekozen :attribute bestaat niet.',
    'in' => ':Attribute: kies een van de mogelijkheden.',
    'integer' => ':Attribute moet een geheel getal zijn.',
    'max' => [
        'numeric' => ':Attribute mag niet groter zijn dan :max.',
        'string' => ':Attribute mag niet meer dan :max tekens hebben.',
        'array' => ':Attribute mag niet meer dan :max onderdelen hebben.',
    ],
    'min' => [
        'numeric' => ':Attribute moet minstens :min zijn.',
        'string' => ':Attribute moet minstens :min tekens hebben.',
        'array' => ':Attribute moet minstens :min onderdelen hebben.',
    ],
    'password' => [
        'uncompromised' => 'Dit wachtwoord komt voor in een bekend datalek. Kies een ander wachtwoord.',
    ],
    'not_regex' => ':Attribute bevat ongeldige tekens.',
    'regex' => ':Attribute heeft niet de juiste vorm.',
    'required' => ':Attribute is verplicht.',
    'string' => ':Attribute moet tekst zijn.',
    'unique' => ':Attribute is al in gebruik.',
    'url' => ':Attribute is geen geldig webadres; begin met https://.',
    'uuid' => ':Attribute is geen geldige verwijzing.',

    'attributes' => [
        'current_password' => 'huidige wachtwoord',
        'email' => 'e-mailadres',
        'name' => 'naam',
        'password' => 'wachtwoord',
        'remember' => 'ingelogd blijven',
    ],
];
