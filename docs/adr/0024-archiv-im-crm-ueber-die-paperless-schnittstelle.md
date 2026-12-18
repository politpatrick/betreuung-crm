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
- **Kennzeichen „EspoCRM-Ablage“** (vom Büro selbst abgelegt; Posteingang lässt es aus, keine Frist) ist im Archiv kein
  Tag: nicht in Liste, Filter und Auswahl, im Dokument nur der Hinweis „vom Büro abgelegt“, beim Speichern bleibt es
  immer erhalten. Sonst holte das Entfernen ein abgelegtes Dokument zurück in den Posteingang. Der Name bleibt, weil
  der Code den Tag über ihn findet.
- **Einrichtung bleibt in paperless** (Tags, Korrespondenten, Speicherpfade verwalten, Arbeitsabläufe, E-Mail-Abruf,
  Benutzer, Papierkorb): Knopf „Verwaltung in paperless“.

## Folgen

- Teil 2 (1.77.0):
  - **Hochladen** über `post_document` mit dem Tag der gewählten Person (ohne Person nur Administratoren); den
    Posteingang-Tag setzt paperless, das Dokument läuft also wie jeder Eingang durch den Posteingang. Höchstens 30 MB
    je Datei (Base64 im Aufruf, PHP nimmt 50 MB je Aufruf).
  - **Notizen** (paperless `notes`): paperless kennt nur den Zugang des Büros, darum endet eine Notiz aus dem Büro mit
    „— Name“; daraus entstehen Verfasser und „eigene Notiz“ (löschen nur eigene, Administratoren alle).
  - **Verlauf** (paperless `history`, Audit-Log) in Worten; technische Felder entfallen, Personen-Tags erscheinen als
    Person bzw. „andere Person“, der Vorgang mit Namen, wenn man ihn sehen darf.
  - **Vorschläge** von paperless (`suggestions`) für Typ, Korrespondent, Tags und Datum als Knöpfe; übernommen erst
    mit „Speichern“.
  - **Wortvorschläge** beim Tippen (`search/autocomplete`) nur für Administratoren: der Suchindex enthält Wörter aller
    Dokumente, auch von Personen, die andere Nutzer nicht sehen dürfen.
  - **Ansichten** (gemerkte Suchen) je Nutzer in den Einstellungen des Büros (`betreuungArchivAnsichten`), nicht als
    „Saved Views“ in paperless: deren Filterregeln sind nummerierte Codes, die sich mit Updates ändern können.
- Filter „Tags“: alle gewählten müssen passen („eines davon“ ließe sich mit den Rechten des CRM nicht sauber verbinden).
