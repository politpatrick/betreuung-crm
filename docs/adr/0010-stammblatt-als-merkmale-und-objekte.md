# 0010 Stammblatt: typisierte Felder, Merkmal-Einträge und eigene Objekte

**Status:** angenommen (Dezember 2026)

## Kontext

Das Formular „Erstgespräch und Stammblatt“ des Nutzers soll vollständig in der Oberfläche der Person erfasst und in
Vorlagen abrufbar sein. Es enthält drei Arten von Angaben: einzelne Werte (Geburtsort, Versichertennummer,
Patientenverfügung), eine Matrix je Lebensbereich (B2–B5, B10, B11: Ist-Stand, Ressourcen, Wunsch, Ziel, Quelle/Status;
rund 45 Zeilen × 5 Spalten) und Listen (Konten, Schulden, Verträge, Befreiungen, Ziele, informierte Stellen).

## Entscheidung

1. **Einzelwerte** werden Felder der Person (filterbar, in Logik nutzbar, z. B. Notfallübersicht).
2. **Die Matrix** wird ein eigenes Objekt *Stammblatt-Merkmal* (Bereich, Merkmal aus festem Katalog, fünf Textspalten,
   Quelle, Status) statt ~225 Felder. Der Katalog liegt in den Metadaten; das Panel zeigt je Bereich alle
   Katalog-Zeilen, auch unerfasste.
3. **Listen** nutzen vorhandene Objekte, wo sie dasselbe meinen: Verträge und Versicherungen sind regelmäßige Zahlungen
   (mit Kategorie und Vertragsangaben), Schulden sind Vermögensposten der Seite Verbindlichkeit, informierte Stellen
   sind Rollen an der Verknüpfung Person↔Institution/Kontakt. Neu sind nur *Ausweis/Befreiung* (Ablauf mit Aufgabe)
   und *Ziel* (fließt in die Berichte).
4. **Jedes Feld der Person ist Platzhalter** (`{{betreuter.<feld>}}`), automatisch formatiert; Listen als
   wiederholte Tabellenzeilen.

## Folgen

- Die Matrix ist erweiterbar ohne Datenbankänderung (Katalog), aber nicht einzeln filterbar wie Felder.
- Verträge ohne Beitrag sind Zahlungen mit Betrag 0.
- Die Reiterleiste verteilt auch Feldbereiche; „Bearbeiten“ zeigt alle Feldbereiche.
