# Oberfläche: Vorgaben und Erwartungen des Nutzers

Gesammelt aus der Zusammenarbeit; beim Bauen neuer Masken gilt alles hier. Neue Vorgaben des Nutzers hier ergänzen.

## Grundsätze

- **Zusammenhang statt Suchen**: Was zu einer betreuten Person, einem Vorgang, einer Institution oder einem Kontakt
  gehört, erscheint dort automatisch – Verknüpfungen entstehen aus Dokumenten, Vorgängen und Aufgaben, nicht von Hand.
- **Nichts doppelt, keine Reste**: kein Panel zweimal (Haupt- und Seitenspalte), keine Vertriebsbegriffe (Firma, Support,
  Verkaufschance, Fall), keine leeren Panels ohne Sinn.
- **Bezeichnungen aus dem Glossar**, überall gleich (Vorgang, Aufgabe, Aufgabenart, Institution, Ansprechpartner …).
- **Gleiche Namen unterscheidbar**: grauer Zusatz in Auswahlfeldern (Vorgang → Person, Person → Aktenzeichen/Geburtsdatum,
  Kontakt → Institution/Ort, Institution → Ort; `betreuung:auswahl-zusatz`, global über `fields.link*.view`).

## Felder

- **Jedes Auswahlfeld ist ein Suchfeld**: sichtbares Textfeld, Treffer darunter, jedes Wort zählt, Umlaute egal, Pfeile
  und Enter, Escape verwirft. Eigene Masken nutzen `betreuung:suchauswahl` (`Suche.init/focus/setValue`), keine
  `<select>` ohne das. Mehrwortsuche auch serverseitig (Vorgänge: Wort für Wort über Name, Beschreibung, Nummer, Person).
  In EspoCRM-Masken gilt das global: Auswahlfelder (enum) über `fields.enum.view` → `betreuung:views/fields/enum`,
  Anrede im Namensfeld über `fields.personName.view`; Verknüpfungen (link) sind ohnehin Suchfelder. Filter bleiben EspoCRM.
- **Datum immer `31.12.2026`**, unabhängig von der Browsersprache. Eigene Masken dürfen `<input type="date">` schreiben,
  rufen aber im `setup()` `Datum.einrichten(this)` auf (`betreuung:datum-eingabe`): Textfeld mit dem Kalender von
  EspoCRM, nach außen weiter ISO. `tests/js/datum-test.cjs` prüft das.
- **Vorschläge vorausfüllen**, nie still überschreiben: Was der Nutzer von Hand geändert hat, bleibt.
- **Fehlendes direkt aus dem Feld anlegen**: erweiterbare Auswahllisten (Feldparameter `erweiterbar`: Vorgangsart,
  Aufgabenart, Art der Institution, Rolle, Wohnform) mit **+** und „„…“ neu anlegen“ unter den Treffern – gilt dann
  für alle. Verknüpfungen zu Institution, Kontakt, betreuter Person und Vorgang mit **+** (Schnellerfassung, getippter
  Name und die Person des Datensatzes vorbelegt; `betreuung:anlegen`, für Verknüpfungen mit eigener EspoCRM-Ansicht
  `betreuung:link-erweiterung`). Absender/Empfänger (link-parent): Art als Suchfeld, „+“ für die gewählte Art.
  Brief-Dialog: Empfänger der Person, dann das übrige Adressbuch, „+“ Institution/Kontakt. Feste Listen (Status,
  Vergütung, Anrede) ohne +.
- **Bewusst ohne Suchfeld**: Filter der Listen (EspoCRM), Aufgabenkreise (Mehrfachauswahl mit Tippen, feste Liste),
  ja/nein-Spalten der Abrechnung, Einstellungen/Administration außer enum.

## Panels und Masken

- **Beide Spalten nutzbar**, Anordnung je Benutzer und Maskenart über „Panels anordnen“ (Person, Vorgang, Institution,
  Kontakt); neue Panels müssen darin auftauchen.
- **Begriffe (Wunsch 15.12.2026):** `Contact` heißt **Person** (Personen), `Meeting` **Kontakt** (Kontakte, früher
  Kontaktnachweis). „Kontakte“ als vCard/Adressbuch des Handys und feste Wendungen („letzter Kontakt“) bleiben.
- **Symbole:** ein Begriff, ein Symbol – und kein Symbol für zwei Dinge. Home = Haus (`fa-house`), Unterwegs = offene Tür
  (`fa-door-open`), Verzeichnis = Lupe (`fa-magnifying-glass`), Kontakt = Handschlag (`fa-handshake`, auch Gruppe
  „Kontakt“, Unterwegs, Übergabe), Gespräche = Sprechblasen, Registrierung = Stempel (`fa-stamp`), Bestandsliste =
  `fa-clipboard-list`, betreute Person = `fa-user-shield`. Bereichssymbole kommen aus `clientDefs.<Bereich>.iconClass`
  (im Code `betreuung:symbol`), nicht fest eintragen.
- **Seiten mit Reitern** (Verzeichnis, Organisation) erben von `betreuung:views/reiter-seite`: Listen mit Suchfeldern
  und Knöpfen, eigene Ansichten ohne eigene Überschrift. Kein „Liste öffnen“ neben einer Seite, die die Einträge schon
  zeigt.
- **Zurück** (Wunsch 14./15.12.2026): nur wenn die vorige Ansicht eine **Detailseite** war, als Knopf „‹ Zurück“ links
  neben „Bearbeiten“ (Browserverlauf); Detailseiten von betreuter Person, Vorgang, Institution, Person, Aufgabe, Kontakt
  und Dokument (`clientDefs.<Bereich>.betreuungZurueck`, `lib/zurueck-start.js`).
- **Verzeichnis** (Wunsch 14.12.2026): Vorgänge, Aufgaben, Kontakte, Dokumente, Institutionen, Personen auf einer
  Seite mit Reitern (`clientDefs.BetreuungVerzeichnis.reiter`), darunter Suchfelder, Knöpfe, Liste; ersetzt die sechs
  Menüpunkte (Migration `Menue`), die alten Listenadressen führen auf den Reiter (`lib/verzeichnis-start.js`).
- **Suchfeld über Listen = alle Spalten** (Wunsch 14.12.2026): `Classes/Select/AlleSpalten` (selectDefs
  `textFilterClassName`) sucht über die Spalten des Listen-Layouts und `textFilterFields`, jedes Wort muss vorkommen;
  Auswahlfelder über die Bezeichnung, Absender/Empfänger/„Bezieht sich auf“ über Unterabfragen, Datum als 24.11.2026,
  11.2026, 2026. Neue Hauptliste → dort eintragen.
- **Registerleisten überall wie an der Person** (Wunsch 14.12.2026): Segment-Steuerung über die volle Breite,
  umbrechend (auf dem Handy einzeilig zum Wischen, gewählter Reiter sichtbar), ohne Unterstrich, 12 px Abstand – im
  Thema für `.record .tabs` und `.bt-segment`; keine eigenen Abstände
  oder Breiten in einzelnen Seiten. „Panels anordnen“ zeigt die Panels getrennt nach Reitern (gleiche Leiste oben).
- **Thematische Reiter über der ganzen Seite** (Person: Allgemein · Vorgänge & Aufgaben · Dokumente · Finanzen); sie
  schalten Feldbereiche und Panels beider Spalten um. Neue Panels in `clientDefs.<Entität>.betreuungReiter` einem
  Reiter zuordnen, sonst landen sie unter „Weitere“.
- **Person**: Institutionen = Organisationen, Personen = Privatpersonen; „Offene Aufgaben“ (eigene und die ihrer
  Vorgänge, nach Fälligkeit, Überfälliges rot); Aufgaben-Panel ebenso nach Fälligkeit.
- **Institution**: Ansprechpartner, Organisationseinheiten, Betreute Personen, Vorgänge, Aufgaben, Dokumente – eine
  Organisation zählt mit Einheiten und Ansprechpartnern. Reiter (seit 14.12.2026): Allgemein · Betreute & Vorgänge ·
  Dokumente · Verlauf.
- **Vorgang**: Reiter Überblick · Aufgaben & Verlauf · Dokumente; Dokumente als eine Liste wie an der Person (ersetzt
  „Schriftstücke“, Volltext über das paperless-Feld „Vorgang“). Kontakt, Aufgabe und Dokument ohne Reiter (zu kurz).
- **Kontakt**: Betreute Personen, Vorgänge, Aufgaben, Dokumente.
- **Anschriften der Institution**: Postanschrift (Feld `billingAddress`, maßgeblich für Briefe, sonst Hausanschrift) und
  Hausanschrift (`shippingAddress`). Neue Einheit über „Gehört zu“: beide Anschriften der Organisation als Vorschlag, nur
  in noch leere Anschriften. Anschriften für Briefe und Anträge immer über `Tools/Adressbuch/Anschrift` (`block()`,
  `teile()`), damit Brief und Vergütungsantrag gleich aussehen.
- **Dokument**: „In ONLYOFFICE bearbeiten“, „In paperless ablegen“, „In paperless öffnen“ als eigene Knöpfe neben
  „Bearbeiten“. „Neues Schreiben“ (leer oder aus Briefvorlage, ONLYOFFICE) an Person, Vorgang und in der Dokumentliste;
  „Datei hochladen“ ist das Anlegen von EspoCRM. **Dokumenttyp** wie in paperless (Suchfeld, paperless führt, Abgleich in
  beide Richtungen: `Tools/Paperless/DokumenttypAbgleich`).
- **Detailseite Dokument** (Wunsch 14.12.2026): links (3/4) das Dokument selbst (Archiv-PDF aus paperless über
  `betreuungPaperlessVorschau`, sonst PDF-Anhang, sonst Hinweis), **so lang wie die rechte Spalte**; rechts (1/4)
  untereinander Felder (einspaltig), Institutionen, Zuständig (`betreuung:views/document/record/detail`, Quelle in
  `dokument-vorschau.js`). Schmal: Felder zuerst; Handy: Link statt eingebettetem PDF.
- **Dokumente an Person und Vorgang** (Wunsch 14.12.2026): eine Liste wie die Seite Dokumente, nur für den Bezug
  (Spalten, Filterzeile, Volltext nur in seinen Dokumenten, Hinweis auf Schriftstücke nur in paperless); ersetzt
  „Schriftstücke“ (`betreuung:views/panels/dokumente-liste`). Spaltenfilter in Panels nur mit Klasse `bt-spaltenfilter`.
- **Volltext grenzt die Liste ein** (Wunsch 15.12.2026): Ergebnis einer Volltextsuche sind die Einträge der bestehenden
  Liste (mit allen übrigen Filtern), keine eigene Trefferliste; höchstens eine Zeile unter dem Treffer mit der Fundstelle
  (`<mark>`). Im Verzeichnis per Umschalter „Spalten | Volltext“ an der Listensuche (`betreuung:volltext-liste`), am
  Reiter Dokumente als eigene Suchzeile in Form und Maßen der Listensuche (`betreuung:volltext`) – eigene Suchfelder
  immer an die Suchzeile von EspoCRM angleichen.
- **Keine Funktionen im „…“ verstecken** (Wunsch des Nutzers): Was ein Panel betrifft, steht beschriftet in dessen Kopf;
  übrige eigene Aktionen in Gruppen nach Zweck neben „Bearbeiten“ (Person: Kontakt, Akte); im „…“ bleibt nur Seltenes
  (Panels anordnen, Löschung, Standardfunktionen von EspoCRM). Verteilung über `clientDefs.<Bereich>.aktionen`
  (`gruppen`, `panels`), umgesetzt von `betreuung:aktionsleiste`; neue Aktion → dort einordnen, Test
  `tests/js/aktionsleiste-test.cjs`.
- **Begriffe**: Bezeichnungen von EspoCRM mit „Firma“ in genutzten Bereichen überschreiben (Institution);
  `tests/js/beschriftung-test.cjs`.
- **Dashboard**: zwei Spalten (Aufgaben, Kalender | offene Vorgänge, E-Mails).
- Listen zeigen standardmäßig Organisationen bzw. Privatpersonen; Einheiten und Ansprechpartner über Filter.

## Posteingang

- Person, Absender (aus dem Briefkopf, zuerst unter Institutionen/Kontakten der Person), Dokumenttyp, Dokumentdatum (aus
  dem Text) und **Vorgang werden vorausgewählt**; ★ markiert Vorschläge.
- Neuer Vorgang heißt „Absender – Freitext“; der Titelvorschlag übernimmt den Freitext.
- Nur Vorgänge der gewählten Person (offene zuerst, abgeschlossene wählbar); Aufgabe mit Aufgabenart optional.

## Gestaltung (Thema „Betreuung“, Plan 36)

- **Keine festen Farben** in eigenen Masken (`#hex`, `rgba(…)`): nur Variablen des EspoCRM-Themas, z. B.
  `--state-danger-text`/`--state-warning-text` für Warntext, `--brand-primary`, `--default-border-color`,
  `--table-bg-accent`, `--default-heading-bg-color`, `--text-muted-color`. Ohne Ersatzwert schreiben – eine erfundene
  Variable (früher `--danger`) greift sonst still auf die feste Farbe zurück. Test `tests/js/farben-test.cjs`;
  Ausnahme nur Druckansichten im eigenen Fenster.
- Gestaltung gehört ins Thema (`css/thema.css`, Variablen überschreiben), nicht in einzelne Masken.
- **Designvorgabe des Nutzers (12/2026):** Apple-Stil nach refero „Apple — Style Reference“, für die Arbeit angepasst:
  Grund `#f5f5f7`, Text `#1d1d1f`, nur ein Blau `#0071e3` für gefüllte Knöpfe und Auswahl, Links `#0066cc`, Haarlinien
  `#d2d2d7`, Feldränder aber `#86868b` (3:1 zum Grund); **keine Schatten** an Karten, Knöpfen und Leisten (Tiefe über
  Flächenwechsel); Knöpfe als Pille, Karten und Felder 8 px; Fokusring 2 px deckendes Blau mit 2 px Abstand (dunkel
  `#2997ff`), Trefferflächen in Listen mindestens 24 px; leere Felder zeigen „–“; Text 15 px, Tabellen 14 px (Cockpit muss ohne Scrollen passen). Dunkel ist
  abgeleitet. Eigene Seiten nutzen den Seitenkopf `betreuung:seitenkopf` und Reiter als `.bt-segment`.
- **Dienste im selben Stil, nur über offizielle Wege:** ONLYOFFICE-Farbthemen „Betreuung hell/dunkel“
  (`tools/onlyoffice-thema.py`, im Editor einmal unter Anzeigen → Thema der Benutzeroberfläche wählen – ONLYOFFICE 10
  wendet ein eigenes Thema beim Öffnen nicht von selbst an); paperless Titel, Logo, Akzentfarbe
  `#0066cc` (`tools/paperless-gestaltung.sh`). Einzige Ausnahme vom Verzicht auf eigenes CSS (Wunsch des Nutzers,
  18.12.2026): paperless kennt nur eine Akzentfarbe für hell und dunkel und nimmt sie auch als Schrift – keine Farbe
  ist in beiden Modi lesbar. Der Vorschaltdienst hängt deshalb an paperless' `styles.css` wenige Regeln an
  (`paperless-stil` in `tools/dienste/compose.yaml`): Kopfzeile weiß, im Dunkelmodus nur `--pngx-primary-lightness`
  angehoben. Nur Variablen und Kopfzeile, sonst nichts; benennt paperless Datei oder Variablen um, gilt still wieder
  paperless' eigene Darstellung.
- **Farbschema je Bereich:** Farbe steht nur in `clientDefs.<Bereich>.color` (Apples Systemfarben, Liste in
  `tests/farbschema-test.php`); Symbole über `betreuung:symbol`. Neuer Bereich → Farbe des passenden Aspekts.
- Tippflächen auf dem Handy ab 44 px; Bewegung, Transparenz und Kontrast folgen den Systemeinstellungen
  (`prefers-reduced-motion`, `prefers-reduced-transparency`, `prefers-contrast`).
- Prüfen hell und dunkel, Desktop und Handy: `tools/browser.mjs` mit `schema:dark`, `handy:`,
  `medien:prefers-reduced-transparency=reduce`.

## Erwartungen an Antworten

- Deutsch, knapp; bei Fragen zum Modell Abwägung und klare Empfehlung.
- Ehrlich trennen, was geprüft ist und was nur im Browser sichtbar wäre.
