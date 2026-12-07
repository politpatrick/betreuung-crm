# 0011 Verlauf mit gültig ab/bis, Vorgangsvorlagen mit Rückfluss in die Stammakte

**Status:** angenommen (Dezember 2026, Entscheidung des Nutzers)

## Kontext

Die Stammakte soll Veränderungen sichtbar machen (z. B. Pflegegrad 2 → 3, Hausarztwechsel) und mit den Vorgängen
zusammenhängen: Standardvorgänge sollen aus Vorlagen entstehen, Daten aus Stammdaten und Erstgespräch übernehmen, und
was im Vorgang herauskommt, soll in der Stammakte erscheinen.

## Entscheidung

1. **Verlauf:** Stammblatt-Merkmale und Rollen in der Akte haben *gültig ab/bis*. „Neuer Stand“ legt einen neuen
   Eintrag an und beendet den bisherigen am Vortag (wie Folgezahlungen); Bearbeiten bleibt für Korrekturen. Ansichten
   und Vorlagen zeigen den Stand zu einem Stichtag. Einzelfelder der Person werden **nicht** zu Zeitreihen; ihre
   Änderungen stehen mit Datum im EspoCRM-Änderungsprotokoll (Feld „protokolliert“).
2. **Quellen:** Dokumente hängen als Nachweise an Merkmalen und an Rollen in der Akte (Vorgänge haben sie schon).
3. **Vorgangsvorlagen** sind ein bearbeitbares Objekt (wie Abrechnungsvorlagen), von der Erweiterung mit
   Standardvorgängen befüllt; unveränderte Vorlagen werden bei Updates erneuert, geänderte bleiben.
4. **Rückfluss:** Ein Vorgang kann einer Stammblatt-Zeile zugeordnet sein (aus der Vorlage); die Zeile zeigt ihre
   Vorgänge, das Ergebnis beim Abschluss wird als neuer Stand der Zeile vorgeschlagen.

## Folgen

- Mehr Einträge je Merkmal; das Panel zeigt standardmäßig nur den aktuellen Stand.
- Einzelfelder haben keinen „Stand zum Stichtag“ in Vorlagen (immer aktuell); wer das braucht, nutzt das Merkmal.
