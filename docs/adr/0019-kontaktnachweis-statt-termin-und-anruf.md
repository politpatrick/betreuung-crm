# 0019 Kontaktnachweis: ein Objekt für Termin, Telefonat und Aktennotiz

**Status:** angenommen (Dezember 2026, Entscheidung des Nutzers; Plan 25)

## Kontext

EspoCRM bringt zwei Objekte für Begegnungen mit: *Termin* (Meeting) und *Anruf* (Call). Beide funktionieren gleich
(Datum, Dauer, Status, Bezug, Teilnehmer). Das Büro hatte den Termin um Kontaktart, Ort, Anwesende, Eindruck und Zusagen
erweitert; der Anruf hatte nichts davon. Aktennotizen entstanden als interner Brief (Dokument). Für den Bericht nach
§ 1863 BGB braucht es zwei getrennte Angaben: persönliche Kontakte mit der betreuten Person (6.1) und die Zusammenarbeit
mit Dritten (6.2). „Letzter persönlicher Kontakt“ und die Warnung nach drei Monaten zählten bisher jede Begegnung, auch
Telefonate mit Ämtern.

## Entscheidung

- Der **Termin ist das eine Objekt**. In der Oberfläche heißt er **„Kontaktnachweis“**, weil „Kontakt“ allein schon der
  Adressbucheintrag ist. Arten sind unter anderem Hausbesuch, Im Büro, Klinik/Heim, Telefonat, Video, Schriftlich,
  Begleitung, Fallkonferenz und **Aktennotiz**.
- Neues Feld **„mit wem“**: *mit der betreuten Person* (Vorgabe) oder *für die Person (mit Dritten)*, dann mit
  **Gesprächspartner/in** aus dem Adressbuch (Institution oder Kontakt).
- **Für „Letzter persönlicher Kontakt“ zählen nur Kontakte mit der Person**, ohne Aktennotizen (§ 1821 Abs. 5 BGB).
- Der **Anruf** verschwindet aus Menü, Schnellerfassung und Aktivitäten. Alte Anrufe werden weiter gelesen (Verlauf,
  Kalender, Bericht, letzter Kontakt) und zählen als Kontakt mit der Person.
- An der Person zeigt der Reiter **„Persönliche Kontakte“** alle Kontaktnachweise mit Filtern und Schnellerfassung. Im
  Bericht trennen die Platzhalter `{{kontakte}}` (6.1) und `{{kooperation}}` (6.2).

## Folgen

- Kalender, Erinnerungen und Kalender-Abo bleiben unverändert, weil das Objekt technisch der Termin bleibt.
- Bestand: Termine ohne „mit wem“ gelten als „mit der Person“; so wurden sie bisher gezählt.
- Die zwei vorhandenen Aktennotiz-Dokumente bleiben Dokumente. Neue Aktennotizen entstehen als Kontaktnachweis.
- Ein Umbenennen des Objekts in der Datenbank gibt es nicht. Code und Schnittstellen sprechen weiter von `Meeting`.
