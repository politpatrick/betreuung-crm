# 0011 Verlauf mit gültig ab/bis, Aufgabenvorlagen mit Rückfluss in die Stammakte

**Status:** angenommen (Dezember 2026, Entscheidung des Nutzers)

## Kontext

Die Stammakte soll Veränderungen sichtbar machen (z. B. Pflegegrad 2 → 3, Hausarztwechsel) und mit der laufenden Arbeit
zusammenhängen: wiederkehrende Abläufe sollen aus Vorlagen entstehen, Daten aus Stammdaten und Erstgespräch übernehmen,
und was dabei herauskommt, soll in der Stammakte erscheinen.

## Entscheidung

1. **Verlauf:** Stammblatt-Merkmale und Rollen in der Akte haben *gültig ab/bis*. „Neuer Stand“ legt einen neuen
   Eintrag an und beendet den bisherigen am Vortag (wie Folgezahlungen); Bearbeiten bleibt für Korrekturen. Ansichten
   und Vorlagen zeigen den Stand zu einem Stichtag. Einzelfelder der Person werden **nicht** zu Zeitreihen; ihre
   Änderungen stehen mit Datum im EspoCRM-Änderungsprotokoll (Feld „protokolliert“).
2. **Quellen:** Dokumente hängen als Nachweise an Merkmalen und an Rollen in der Akte (Vorgänge haben sie schon).
3. **Aufgabenvorlagen** (bearbeitbares Objekt, mitgeliefert befüllt; unveränderte werden bei Updates erneuert)
   legen **Aufgaben** an – in einem bestehenden Vorgang (Thema, ADR 0001), vorgeschlagen nach Name bzw. Vorgangsart;
   ein neuer Themen-Vorgang nur auf Wunsch. *Korrektur in 1.16.0:* 1.15.0 hatte „Vorgangsvorlagen“, die je Verfahren
   einen Vorgang anlegten – das widersprach ADR 0001 und der Arbeitsweise des Nutzers.
4. **Rückfluss:** Die Aufgabe trägt Stammblatt-Zeile, Beteiligte (Institutionen, Kontakte), Dokumente und Ergebnis;
   die Zeile zeigt ihre Aufgaben, das Ergebnis beim Erledigen wird neuer Stand der Zeile. Fristaufgaben aus
   „bis“-Daten (Stammblatt, Rollen) entstehen per Klick als Aufgaben.

## Folgen

- Mehr Einträge je Merkmal; das Panel zeigt standardmäßig nur den aktuellen Stand.
- Einzelfelder haben keinen „Stand zum Stichtag“ in Vorlagen (immer aktuell); wer das braucht, nutzt das Merkmal.
