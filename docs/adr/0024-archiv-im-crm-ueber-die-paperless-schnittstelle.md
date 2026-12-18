# 0024 Archiv im CRM über die versionierte Schnittstelle von paperless

**Status:** angenommen (Dezember 2026, Entscheidung des Nutzers) – Teil 1: Suchen, Ansehen, Bearbeiten

## Kontext

Für die tägliche Arbeit mit den Dokumenten soll niemand in die Oberfläche von paperless wechseln müssen (eigene
Gestaltung, eigene Begriffe, eigene Rechte). Eine eigene Oberfläche darf aber bei paperless-Updates nicht brechen und
keine Suche nachbauen, die paperless besser kann.

## Entscheidung

- **Seite „Archiv“ im CRM** (`#BetreuungArchiv`, `views/archiv`, `Tools/Archiv/Archiv`): Suche, Filter (Person,
  Korrespondent, Dokumenttyp, Tags, Zeitraum, „ohne Person“ für Administratoren), Sortierung, „Ähnliche Dokumente“;
  Vorschau und Angaben bearbeiten (Titel, Datum, Korrespondent, Typ, Personen, Vorgang, Tags).
- **Gesucht wird in paperless**, mit dessen Suchindex und Suchsyntax (Volltext, Wortformen, „…“, AND/OR/NOT, Feldsuche);
  das CRM ergänzt nur die Wortteil-Suche (`Volltext::abfrage`) und die Fundstelle.
- **Nur über die REST-Schnittstelle mit fester Version** (`Client`, `Accept: …; version=10`), keine nachgebaute
  Oberfläche und keine Datenbank von paperless. Ändert paperless die Schnittstelle, betrifft das den Client;
  `tests/archiv-test.php` prüft als Schnittstellentest nur lesend gegen die laufende Instanz (nach jedem Update).
- **Rechte des CRM:** sichtbar sind Dokumente lesbarer Personen, im Posteingang noch nicht zugeordnete (wie im
  Posteingang), für Administratoren alles. Tags fremder Personen bleiben beim Speichern unberührt; das Dokument im CRM
  übernimmt Titel und Datum.
- **Ersatz für die Oberfläche von paperless** (Wunsch des Nutzers): Liste als Tabelle über die volle Breite, 50 je
  Seite mit Seitenzahlen (auch bei Tausenden Dokumenten), Detail als eigene Ansicht mit Vor/Zurück durch die Treffer
  und „Zurück zur Liste“ mit derselben Suche (Sitzung); **Fassungen** (paperless `versions`) mit Ansehen und
  Herunterladen. Alle Links des CRM auf Dokumente (Posteingang, Schriftstücke, Dokument, Aufgaben aus Posteingang und
  Fristen-Webhook) führen ins Archiv (`Archiv::adresse`), nicht mehr nach paperless; in der Mac-App zeigt der Tab
  „Archiv“ diese Seite, paperless öffnet sich nur noch über „Verwaltung in paperless“ (Administratoren) als eigener Tab.
- **Einrichtung bleibt in paperless** (Tags, Korrespondenten, Speicherpfade verwalten, Arbeitsabläufe, E-Mail-Abruf,
  Benutzer, Papierkorb): Knopf „Verwaltung in paperless“.

## Folgen

- Teil 2: Hochladen, Notizen, Verlauf, Eingabehilfe aus dem Suchindex, gespeicherte Ansichten.
- Filter „Tags“: alle gewählten müssen passen („eines davon“ ließe sich mit den Rechten des CRM nicht sauber verbinden).
