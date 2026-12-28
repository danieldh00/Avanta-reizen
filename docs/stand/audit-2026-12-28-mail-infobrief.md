# Audit 28-12-2026: mail en infobrief

- **Wat**: de punten M37, M39 en L48 t/m L53 van de audit.
- **Thread**: herstel aanmeldingen, betalingen en reizen
- **Migraties**: geen

## Gebouwd
- `InfobriefSender` controleert de mailserver bij starten, bij opnieuw proberen en per mail.
- `MailText`: `plain` voor een regel in een mail, `subject` voor een onderwerp, `unescape` voor de tekstversie.
- `<x-mail::rich>` voor opgemaakte tekst: HTML in de HTML-versie, `RichTextAsText` in de tekstversie.
- `TripDirectory::forMessages`: komende vertrekken, daarna die van de laatste 60 dagen.

## Bewust zo
- De mailtransport slaat een mail zonder mailserver nog steeds over met een regel in het logboek. Alleen de infobrief en
  de uitnodiging melden het in het scherm; een wachtwoordlink meldt het niet, omdat dat antwoord voor een onbekende is.
- De captcha blijft een punt in de livegang-controle; hij stond daar al.
