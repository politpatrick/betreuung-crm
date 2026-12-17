# 0023 Eigene Stammdatenfelder über den Feld-Manager, eingehängt in die Themenkarten

**Status:** angenommen (Dezember 2026, Entscheidung des Nutzers)

## Kontext

Jedes Büro erfasst etwas, das der mitgelieferte Katalog nicht kennt (Haustier, Vereinsmitgliedschaft, eigene
Kennnummern). Solche Angaben sollen wie die übrigen Stammdaten in der Akte stehen – in der Themenkarte, im Gespräch, im
Aktenauszug, im Vorgang, im Stammblatt und als Platzhalter – und sich zu Standardvorgängen machen lassen (ADR 0012),
ohne dass die Erweiterung sie kennt und ohne dass Updates sie überschreiben.

## Entscheidung

- **Objekt „Eigenes Feld“** (`BetreuungFeld`, Reiter unter Vorlagen): Bezeichnung, Art (Text, langer Text, Auswahl,
  Mehrfachauswahl, Datum, Ja/Nein, Zahl), Werte, Themenkarte und Zeile, Aktiv. Ein Hook legt über den **Feld-Manager
  von EspoCRM** ein Feld an der Person an (`c…`, in `custom/`, im Verlauf); Bezeichnung und Werte ziehen nach, die Art
  ist danach fest.
- **Eine Stelle:** `Stammblatt::bereiche()` hängt die aktiven eigenen Felder in ihre Zeile. Alles, was die Themenkarten
  liest, kennt sie damit; Platzhalter laufen über die allgemeinen Feldwerte; das Stammblatt hat einen Abschnitt „Eigene
  Felder“ (`eigeneFelder.*`).
- **Nur Administratoren** legen an und ändern (Felder gelten für das ganze Büro). **Ausblenden** (Aktiv aus) behält die
  Einträge; **Löschen** nur, solange keine Person einen Eintrag hat (sonst Hinweis aufs Ausblenden).
- **Standardvorgang daraus bilden** (Aktion am Feld): Feld als Hinweis, seine Zeile, Feld in der Beschreibung. Am
  Standardvorgang hilft „Hinweis hinzufügen“ beim Zusammenstellen der Hinweise (Feld, Bedingung, Wert).

## Folgen

- Eigene Felder hängen nur an vorhandenen Zeilen der Themenkarten; die Abdeckung der Zeilen durch Standardvorgänge
  (Test `standardvorgaenge-test`) bleibt gültig.
- Der Feld-Manager ändert die Tabelle (`ALTER TABLE`) – in Tests beendet das die Transaktion; `eigene-felder-test` läuft
  deshalb ohne Transaktion und räumt ausdrücklich auf. EspoCRM lässt beim Löschen die (leere) Spalte stehen.
- Aktenpakete (Export/Import) tragen eigene Felder nur, wenn das Zielbüro dasselbe Feld hat.
