# 0014 Ziele als eigene Einträge, Maßnahmen als Aufgaben mit Unterstützungsform

**Status:** angenommen (Dezember 2026, Entscheidung des Nutzers)

## Kontext

Berichte nach § 1863 BGB fragen nach den Wünschen der Person (5.1), den Zielen und ihrer Umsetzung (5.2) und den
Maßnahmen mit Eingriffsstufe – „Unterstützung vor Vertretung“ (5.3, § 1821 BGB). Bisher stand ein Ziel nur als
Freitext „Ziel/Maßnahme“ in der Stammblatt-Zeile: ein Ziel je Zeile, ohne Stand, ohne Verlauf, Maßnahmen nicht zuordenbar.

## Entscheidung

1. **Ziel** als eigenes Objekt: Bezeichnung, Stammblatt-Zeile (Bereich + Merkmal), Wunsch der Person dazu, bis wann,
   Stand (offen · in Arbeit · erreicht · teilweise erreicht · nicht erreicht · aufgegeben) mit Datum und Begründung,
   Vorgang. Ziele erscheinen in der Themenkarte ihrer Zeile und im Panel „Ziele“ (Person & Wünsche).
2. **Maßnahmen sind Aufgaben** mit den Feldern *Ziel* und *Unterstützungsform* (Beratung · unterstützte Entscheidung ·
   gemeinsames Handeln · stellvertretend mit/ohne Rücksprache).
3. **Berichte**: Platzhalter `ziele.wuensche` (5.1), `ziele.offen` und `ziele.umsetzung` (5.2), `ziele.massnahmen`
   (5.3, je Ziel durchgeführte und beabsichtigte Aufgaben mit Unterstützungsform) und die Tabellenliste `ziele`; die
   mitgelieferten Berichtsvorlagen zeigen sie unter 5. als Vorschlag „laut Akte“.
4. Das Feld „Ziel/Maßnahme“ am Merkmal entfällt; der Platzhalter `merkmale.<bereich>.ziel` fasst die offenen Ziele der
   Zeile zusammen, damit vorhandene Vorlagen weiter funktionieren.

## Folgen

- Bestand: Freitext „Ziel/Maßnahme“ wird bei der Installation als Ziel (Stand offen) übernommen und geleert.
- Erledigte Ziele bleiben ein Jahr in der Karte sichtbar, im Panel „Ziele“ immer.
- Selbst geänderte Berichtsvorlagen bekommen die neuen Blöcke nicht automatisch; die Platzhalter stehen trotzdem bereit.
