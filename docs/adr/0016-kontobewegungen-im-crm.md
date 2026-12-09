# 0016 Kontobewegungen im CRM statt extern

**Status:** angenommen (Dezember 2026, Entscheidung des Nutzers); ersetzt den Plan, Kontoumsätze nur in Hibiscus zu führen

## Kontext

Für die Rechnungslegung (§ 1865 BGB) braucht es jede Kontobewegung im Jahr mit Kategorie und den Abgleich Endbestand =
Kontostand. Bisher führte das CRM nur Stände zu Stichtagen und regelmäßige Zahlungen; Umsätze sollten extern (Hibiscus)
bleiben. Das trennt die Rechnungslegung von der Akte (Zahlungen, Konten, Belege) und erfordert ein zweites Programm.

## Entscheidung

- Neues Objekt **Kontobewegung** (`BetreuungBuchung`) am Vermögensposten; Betrag mit Vorzeichen, Kategorie aus einer
  festen Liste (die Gliederung der Rechnungslegung, an die Kategorien der regelmäßigen Zahlungen angelehnt).
- **Import aus Dateien, kein Online-Banking**: CAMT.053, CSV der Sparkassen (CSV-CAMT) und Volks-/Raiffeisenbanken, sonst
  CSV mit Spaltenzuordnung je Konto. Doppelte über die Bankreferenz, sonst eine Prüfsumme. Die IBAN der Datei muss zum
  Konto passen; ein Endsaldo in der Datei wird als Stand übernommen.
- **Kategorie automatisch**, in dieser Reihenfolge: eigenes Konto als Gegenseite → Umbuchung; passende regelmäßige
  Zahlung; frühere Zuordnung derselben IBAN bzw. Gegenseite; Stichwörter. Keine eigene Regelverwaltung – korrigierte
  Zuordnungen wirken beim nächsten Import.
- **Kassenbuch** = Vermögensposten „Bargeld“ mit Buchungen von Hand, Beleg und Quittung (PDF über ONLYOFFICE).
- **Bestand** an einem Tag = letzter Stand bis dahin plus spätere Bewegungen (ohne früheren Stand rückwärts vom
  nächsten); die Rechnungslegung gleicht mit dem letzten Stand im Zeitraum ab.
- Rechnungslegung als Briefvorlage (Platzhalter `rechnung.*`), Zeitraum ein Jahr bis zum Stichtag.

## Folgen

- Mehr Daten in der Datenbank (alle Umsätze); sie gehören ins Übergabepaket (`vermoegen.json`, je Posten `buchungen`).
- Überweisungen und Kontoabruf bleiben bei der Bank bzw. extern (FinTS/TAN nicht im CRM).
- Verworfen: nur Datei → Bericht ohne Speicherung (keine Zuordnung über das Jahr, kein Abgleich), Regel-Objekt für
  Kategorien (Pflegeaufwand; die frühere Zuordnung lernt ausreichend).
