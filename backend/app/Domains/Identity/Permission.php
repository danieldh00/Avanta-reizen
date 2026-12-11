<?php

namespace App\Domains\Identity;

/**
 * The rights of the CRM, the same keys as the current app (app/src/crm/rights.js). Each right is also a Gate with the
 * same name, so routes use `can:<right>` and code uses Gate::allows('<right>').
 */
enum Permission: string
{
    case Users = 'gebruikers';
    case System = 'systeem';
    case Trips = 'reizen';
    case Bookings = 'aanmeldingen';
    case Messages = 'berichten';
    case Newsletter = 'infobrief';
    case Participants = 'deelnemers';
    case ParticipantsEdit = 'deelnemers.wijzigen';
    case DataIdentity = 'gegevens.identiteit';
    case DataHealth = 'gegevens.gezondheid';
    case DataReligion = 'gegevens.religie';
    case Payments = 'betalingen';
    case Invoices = 'facturen';
    case ExportParticipants = 'export.deelnemers';
    case Privacy = 'avg';
    case Kpis = 'kpis';
    case Media = 'media';
    case Content = 'content';

    /** Dutch description for the user management screen. */
    public function description(): string
    {
        return match ($this) {
            self::Users => 'Gebruikers, rollen en auditlog beheren',
            self::System => 'Technisch beheer: instellingen, vindbaarheid en systeem',
            self::Trips => 'Reizen aanmaken, wijzigen en publiceren',
            self::Bookings => 'Aanmeldingen inzien en status wijzigen',
            self::Messages => 'Berichten via het contactformulier lezen en afhandelen',
            self::Newsletter => 'Infobrieven aan de deelnemers van een vertrek opstellen en versturen',
            self::Participants => 'Deelnemers (NAW en contact) inzien',
            self::ParticipantsEdit => 'Deelnemers wijzigen, samenvoegen en toestemmingen intrekken',
            self::DataIdentity => 'Paspoort- en identiteitsgegevens inzien',
            self::DataHealth => 'Medische gegevens, noodnummer en ouder of voogd inzien',
            self::DataReligion => 'Kerkgenootschap inzien',
            self::Payments => 'Betalingen afboeken',
            self::Invoices => 'Facturen en export naar de boekhouding',
            self::ExportParticipants => 'Deelnemerslijsten exporteren (.xlsx)',
            self::Privacy => 'AVG-verzoeken: gegevens van een deelnemer exporteren (inzage) en een deelnemer wissen',
            self::Kpis => 'Dashboard met kengetallen',
            self::Media => "Fotobibliotheek: foto's uploaden, beschrijven en aan landen koppelen",
            self::Content => "Website: pagina's, blog, veelgestelde vragen en menu's bewerken en publiceren",
        };
    }

    /** Rights on special or identity data (GDPR art. 9 and passports): no "Ingelogd blijven", 2FA required. */
    public function isSpecialData(): bool
    {
        return str_starts_with($this->value, 'gegevens.');
    }
}
