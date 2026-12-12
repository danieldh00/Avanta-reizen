<?php

namespace App\Domains\Mail;

use App\Domains\Settings\SettingField;
use App\Domains\Settings\SettingGroup;
use App\Domains\Settings\SettingSection;
use App\Domains\Settings\SettingType;

/**
 * Instellingen > E-mail: the mail server, notifications to the office, the confirmation to the traveller, the pace of
 * the infobrief and the mail layout. The same settings, defaults and sections as the current app
 * (app/src/beheer/instellingen/e-mail.js); the keys are snake_case like every setting of the new stack.
 */
final class MailSettings
{
    public const MODE = 'mail_mode';

    public const HOST = 'mail_host';

    public const PORT = 'mail_port';

    public const IMPLICIT_TLS = 'mail_secure';

    public const USERNAME = 'mail_user';

    public const PASSWORD = 'mail_password';

    public const FROM_NAME = 'mail_from_name';

    public const FROM_ADDRESS = 'mail_from_address';

    public const REPLY_TO = 'mail_reply_to';

    public const HEADER_COLOR = 'mail_header_color';

    public const FOOTER_TEXT = 'mail_footer_text';

    public const DEFAULT_HEADER_COLOR = '#a95c4c';

    /** Section of the mail server: the screen shows the test mail there. */
    public const SERVER_SECTION = 'mailserver';

    public static function group(): SettingGroup
    {
        return new SettingGroup('e-mail', 'E-mail', 40, [
            new SettingSection(
                self::SERVER_SECTION,
                'Mailserver',
                'De mailserver waarmee de app e-mail verstuurt: via SMTP met inloggen of via een Exchange Online-connector op het WAN-IP van deze server. Zonder server en afzender verstuurt de app niets. Alle mail gaat via de wachtrij in de achtergrond weg; een mail die blijft mislukken staat onder Beheer > Wachtrij.',
                self::serverFields(),
            ),
            new SettingSection(
                'meldingen',
                'Meldingen aan kantoor',
                'Een mail naar kantoor bij een nieuw contactbericht of een nieuwe aanmelding. Werkt alleen met een ingestelde mailserver; een mislukte melding verandert niets aan de inzending.',
                [
                    new SettingField('notify_email', SettingType::Email, 'E-mailadres van kantoor', '', 'Hier komen de meldingen binnen. Leeg = geen meldingen.', max: 200),
                    new SettingField('notify_contact', SettingType::Boolean, 'Melding bij een nieuw bericht via het contactformulier', true),
                    new SettingField('notify_booking', SettingType::Boolean, 'Melding bij een nieuwe aanmelding', true, 'Zonder bijzondere gegevens (geboortedatum, kerk, paspoort, noodnummer, bijzonderheden); die staan alleen versleuteld in het CRM.'),
                ],
            ),
            new SettingSection(
                'bevestiging',
                'Bevestiging aan de reiziger',
                'Na een aanmelding krijgt de reiziger een bevestiging met de referentie, de reisgegevens, de bedragen en de betaalinstructie. Werkt alleen met een ingestelde mailserver; een mislukte mail verandert niets aan de aanmelding.',
                [
                    new SettingField('booking_confirm_enabled', SettingType::Boolean, 'Bevestiging naar de reiziger na een aanmelding', true, 'Een mail aan het opgegeven e-mailadres met de referentie, de reisgegevens, de bedragen en de betaalinstructie. Nooit met bijzondere gegevens.'),
                    new SettingField(
                        'booking_payment_text',
                        SettingType::Textarea,
                        'Betaalinstructie in de bevestiging',
                        "Maak het bedrag binnen 24 uur over naar rekening NL94 RABO 0385 3731 55 t.n.v. Avanta Reizen en vermeld je referentie als omschrijving.\nKies je voor de aanbetaling, dan ontvang je later bericht over het restant.",
                        'Staat onder de bedragen in de bevestiging. Noem rekeningnummer, termijn en dat de referentie in de omschrijving moet. Hoogstens 10 regels.',
                        required: true,
                        max: 1500,
                        pattern: '/^[^\n]*(\n[^\n]*){0,9}$/',
                        patternMessage: 'Gebruik hoogstens 10 regels.',
                    ),
                ],
            ),
            new SettingSection(
                'infobrief',
                'Infobrief',
                'Kantoor stuurt de infobrief aan alle deelnemers van een vertrek (en de ouder of voogd van deelnemers onder de 16) vanuit het CRM. De mails gaan in de achtergrond weg met de mailserver en de opmaak van hierboven; hier stel je het tempo in.',
                [
                    new SettingField('infobrief_per_minute', SettingType::Integer, 'Hoogstens zoveel mails per minuut', 20, 'De infobrief gaat in de achtergrond weg, in dit tempo. Houd het onder de limiet van de mailserver (Microsoft 365: 30 per minuut); een lager getal duurt langer maar wordt minder snel als spam gezien.', min: 1, max: 120),
                ],
            ),
            new SettingSection(
                'mail-opmaak',
                'Mail-opmaak',
                'De opmaak van de mails van de app: het logo van de site bovenaan, een titelbalk in de huisstijlkleur en een voettekst.',
                [
                    new SettingField(self::HEADER_COLOR, SettingType::Text, 'Kleur van de titelbalk', self::DEFAULT_HEADER_COLOR, 'Als #rrggbb; witte tekst moet goed leesbaar blijven (contrast minimaal 4,5). Is de kleur te licht, dan gebruiken de mails de standaardkleur.', required: true, max: 7, pattern: '/^#[0-9a-fA-F]{6}$/', patternMessage: 'Gebruik een kleur als #a95c4c.'),
                    new SettingField(self::FOOTER_TEXT, SettingType::Textarea, 'Voettekst', "Avanta Reizen\nwww.avantareizen.nl", 'Onder elke mail, bijv. naam, adres en website. Hoogstens 6 regels.', max: 500, pattern: '/^[^\n]*(\n[^\n]*){0,5}$/', patternMessage: 'Gebruik hoogstens 6 regels.'),
                ],
            ),
        ]);
    }

    /**
     * @return list<SettingField>
     */
    private static function serverFields(): array
    {
        return [
            new SettingField(self::MODE, SettingType::Choice, 'Manier van versturen', MailMode::Smtp->value, 'SMTP: inloggen bij de mailserver. Exchange Online-connector: Microsoft 365 vertrouwt het WAN-IP van deze server (poort 25, zonder inlog).', choices: [
                MailMode::Smtp->value => 'SMTP met gebruikersnaam en wachtwoord',
                MailMode::Connector->value => 'Exchange Online-connector (op IP-adres)',
            ]),
            new SettingField(self::HOST, SettingType::Text, 'Mailserver', '', 'Bijv. smtp.office365.com, of bij een connector <domein>.mail.protection.outlook.com. Leeg = de app verstuurt geen mail.', max: 253, pattern: '/^((?=.{1,253}$)([a-zA-Z0-9]([a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?\.)+[a-zA-Z]{2,63})?$/', patternMessage: 'Vul een servernaam in zoals smtp.example.nl (zonder https:// of poort).'),
            new SettingField(self::PORT, SettingType::Integer, 'Poort', 587, '587 met STARTTLS (gebruikelijk), 465 met SSL/TLS, of 25 voor een connector.', min: 1, max: 65535),
            new SettingField(self::IMPLICIT_TLS, SettingType::Boolean, 'SSL/TLS vanaf het begin (poort 465)', false, 'Uit: de verbinding wordt met STARTTLS beveiligd; lukt dat niet, dan gaat er niets weg.'),
            new SettingField(self::USERNAME, SettingType::Text, 'Gebruikersnaam', '', 'Alleen bij SMTP; meestal het volledige e-mailadres.', max: 200),
            new SettingField(self::PASSWORD, SettingType::Secret, 'Wachtwoord', '', 'Alleen bij SMTP; bij Microsoft 365 of Gmail vaak een app-wachtwoord. Staat versleuteld opgeslagen.', max: 300),
            new SettingField(self::FROM_NAME, SettingType::Text, 'Naam afzender', 'Avanta Reizen', required: true, max: 100, pattern: '/^[^"<>@\\\\]+$/', patternMessage: 'Gebruik geen aanhalingstekens, <, >, @ of \\.'),
            new SettingField(self::FROM_ADDRESS, SettingType::Email, 'E-mailadres afzender', '', 'Een adres waarvoor de mailserver mag versturen. Leeg = de app verstuurt geen mail.', max: 200),
            new SettingField(self::REPLY_TO, SettingType::Email, 'Antwoordadres', '', 'Waar antwoorden heen gaan (leeg = het adres van de afzender).', max: 200),
        ];
    }
}
