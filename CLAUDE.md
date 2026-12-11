# Betreuung – EspoCRM-Erweiterung

Aktenführung für ein Berufsbetreuungsbüro: EspoCRM 9 (nativ, http://localhost:8090) mit paperless-ngx und ONLYOFFICE
(Docker). Der Nutzer arbeitet deutschsprachig; Oberfläche, Kommentare, Commits und Antworten auf Deutsch.

## Nachschlagen

- **Fachbegriffe**, Bezeichnungen in Oberfläche und Code: [`GLOSSARY.md`](GLOSSARY.md). Neue Begriffe dort ergänzen.
- **Warum** etwas so gebaut ist (Vorgänge/Aufgaben, Adressbuch, Gericht, paperless, ONLYOFFICE …): [`docs/adr/`](docs/adr/).
  Vor einer Änderung am Datenmodell lesen; neue Grundsatzentscheidung → neues ADR.
- **Masken, Felder, Panels** bauen oder ändern: [`docs/agent/oberflaeche.md`](docs/agent/oberflaeche.md) – Vorgaben und
  Erwartungen des Nutzers.
- **EspoCRM-Technik** (Metadaten, Layouts, Hooks, Panels, Client-Views): [`docs/agent/espocrm.md`](docs/agent/espocrm.md) –
  Fallstricke, die schon Zeit gekostet haben.
- **Was als Nächstes kommt** (Bewertung, Phasen, Prüfkriterien): [`docs/plan/entwicklungsplan.md`](docs/plan/entwicklungsplan.md).
- **Wo steckt X, was hängt an Y**: Wissensgraph in `graphify-out/` (Skill `graphify`, Überblick in
  `graphify-out/GRAPH_REPORT.md`); nach größeren Änderungen `/graphify . --update`.

## Arbeitsablauf

1. **Ändern** nur unter `src/` (Server: `src/files/custom/Espo/Modules/Betreuung/`, Browser:
   `src/files/client/custom/modules/betreuung/src/`, Installation/Migration: Schritte in `Modules/Betreuung/Migration/`,
   Reihenfolge in `src/scripts/AfterInstall.php`). Nie direkt
   in `~/Sites/espocrm/custom` – das überschreibt die nächste Installation.
2. **Bauen und installieren**: altes `dist/betreuung-<version>.zip` löschen, `./build.sh`, dann in `~/Sites/espocrm`
   `php command.php extension --file=$HOME/betreuung-crm/dist/betreuung-<version>.zip`. Migrationen sind Klassen in
   `Migration/` (Interface `Schritt`), in `AfterInstall.php` eingereiht, und müssen wiederholt laufen können.
3. **Prüfen** auf der Server-Seite mit einem `php -r 'require "bootstrap.php"; …'`-Aufruf gegen die echte Instanz und
   `for t in tests/*.php; do php $t | tail -1; done` sowie `node tests/js/reiter-test.cjs`. Testdaten danach wieder entfernen (auch paperless-Tags und
   -Korrespondenten). Daten des Nutzers nicht verändern – er arbeitet parallel im Browser.
4. **Browser**: Claude hat ein eigenes Admin-Konto in EspoCRM und paperless (`CLAUDE_BENUTZER`/`CLAUDE_PASSWORT`,
   für den zweiten Anmeldeschritt `CLAUDE_TOTP_SECRET` in `dienste.env`, nie ins Repository oder in Ausgaben). Echte Masken damit prüfen (`node tools/browser.mjs`, Schritte
   siehe Dateikopf; Screenshots in den Scratchpad) – mit den
   Beispielpersonen (Musterstadt), nicht mit Akten des Nutzers; Testeinträge danach entfernen. Im Bericht klar
   trennen: im Browser geprüft vs. nur per Test.
5. **Committen nur auf Zuruf**, dann: Version in `src/manifest.json` erhöhen, Paketname im README anpassen, neues
   `dist/`-Paket bauen (ersetzt das alte), installieren, Tests, gestagten Diff gegen die Werte aus
   `~/Library/Application Support/Betreuung/dienste.env` auf Zugangsdaten prüfen, deutsche Commit-Nachricht mit
   Zusammenfassung. Zugangsdaten gehören nie ins Repository.
6. **Pushen macht der Nutzer** (`! git -C ~/betreuung-crm push origin main`); ein Hook blockiert `git push`.

## Zusammenarbeit

- Bei Umbauten am Modell erst Empfehlung mit Abwägung und Folgen für bestehende Daten nennen, dann bauen.
- Bestand immer mitziehen: Was neu gilt, gilt nach der Installation auch für vorhandene Datensätze.
- Beispieldaten: `php tools/demodaten.php anlegen|entfernen` (Musterstadt); „entfernen“ löscht auch Änderungen des
  Nutzers an den Beispielpersonen.
