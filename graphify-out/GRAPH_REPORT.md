# Graph Report - betreuung-crm  (2026-12-10)

## Corpus Check
- 502 files · ~323,749 words
- Verdict: corpus is large enough that graph structure adds value.

## Summary
- 2924 nodes · 6515 edges · 242 communities (100 shown, 142 thin omitted)
- Extraction: 95% EXTRACTED · 5% INFERRED · 0% AMBIGUOUS · INFERRED: 307 edges (avg confidence: 0.86)
- Token cost: 397,472 input · 0 output

## Community Hubs (Navigation)
- paperless-Anbindung und Korrespondenten
- Vorlagen-Generator und ICD-Daten
- Posteingang-Dienst
- API-Aktionen Aufgaben und Auswertung
- API Angaben, Zahlungen, Abrechnung
- Vergütungsabrechnung
- Entwicklungsplan Phase 2c
- Installation und Adressbuch-Namen
- Hooks Löschsperre, Kontakt, Vertretung
- Controller der Objekte
- Glossar Begriffe
- Kalender-Abo und Buchhaltung
- Quittung, Paketimport, Vertretung
- Ziele und Maßnahmen
- Fristen und Berichtsdaten
- Beteiligte und Akten-Verlauf
- Oberfläche: Reiter und Panels
- Paketimport
- Listenfilter
- Organisationen und Absendererkennung
- Vermögen und Kontobewegungen
- Unterwegs und Beteiligte
- Anforderungen, Löschkonzept, Haushaltsbuch
- EspoCRM-Fallstricke
- Formulare und DOCX-Merge
- Serienbrief und E-Mail-Bezüge
- README Funktionen
- Aktenpaket und Briefkopf
- Posteingang-Oberfläche
- ONLYOFFICE-Editor
- Standardvorgänge und Aufgabenvorlagen
- Aufgaben-Zuordnung zu Vorgang und Person
- Bestandsliste
- Stammblatt-Merkmale
- Build, ONLYOFFICE, PDF-Formulare
- ADRs Vorgänge und Aufgaben
- Auswertungen
- Bereich Akte
- Bereich Zahlungen
- Bereich merkmale
- Bereich PersonVerknuepfung
- Bereich 2026-12-02-berichtsfristen-in-php
- Bereich suchauswahl
- Bereich BriefService
- Bereich Stammblatt
- Bereich entwicklungsplan
- Bereich Registrierung
- Bereich DokumentArchiv
- Bereich Ablauffristen
- Bereich standardvorgaenge-test
- Bereich Buchhaltungsexport
- Bereich compose
- Bereich README
- Bereich GerichtAbgleichen
- Bereich Aufbewahrung
- Bereich CLAUDE
- Bereich Archiv
- Bereich Buchungen
- Bereich Aktenauszug
- Bereich VerguetungsRechner
- Bereich browser
- Bereich Vertretungen
- Bereich Rueckfragen
- Bereich espo-test
- Bereich PdfFormular
- Bereich erstgespraech-test
- Bereich GLOSSARY
- Bereich README
- Bereich modal
- Bereich Loeschung
- Bereich Bezuege
- Bereich PlatzhalterUebersicht
- Bereich 0014-ziele-und-massnahmen
- Bereich loeschung-test
- Bereich reiter-test
- Bereich buchungen
- Bereich Berichtsfristen
- Bereich Angaben
- Bereich FristRechner
- Bereich DocxBriefkopf
- Bereich Email
- Bereich vermoegen
- Bereich beteiligung
- Bereich bezuege
- Bereich compose
- Bereich compose
- Bereich sicherung
- Bereich GLOSSARY
- Bereich Zusammenfuehren
- Bereich OnlyofficeCsp
- Bereich zahlungen
- Bereich aufgaben-aus-vorlage
- Bereich dokumente
- Bereich unterwegs
- Bereich Finanzblatt
- Bereich beteiligte-test
- Bereich GLOSSARY
- Bereich BriefService
- Bereich email
- Bereich auswertung
- Bereich modal
- Bereich panels-anordnen
- Bereich manifest
- Bereich verguetungsantrag
- Bereich compose
- Bereich install-dienste-macos
- Bereich vorgaenge-aus-stammdaten
- Bereich 0017-ebo-ausserhalb-des-crm
- Bereich ansprechpartner
- Bereich stammdaten
- Bereich link-parent
- Bereich paket-einspielen
- Bereich serienbrief
- Bereich GetBetreuterFristen
- Bereich Betreuungsende
- Bereich Kontoauszug
- Bereich compose
- Bereich compose
- Bereich loeschung
- Bereich GLOSSARY
- Bereich brief
- Bereich haushaltsbuch
- Bereich schriftstuecke
- Bereich erstgespraech
- Bereich Jwt
- Bereich DokumentDatum
- Bereich install-espocrm-macos
- Bereich name
- Bereich beteiligt-liste
- Bereich fristen
- Bereich enum
- Bereich email-offen
- Bereich email-zuordnen
- Bereich kalender-abo
- Bereich akte
- Bereich aufgaben
- Bereich vorlagen
- Bereich docx-bau
- Bereich positionen
- Bereich betreuungsdaten
- Bereich platzhalter
- Bereich compose
- Bereich Betreuter
- Bereich README
- Bereich email-versand
- Bereich uebergeordnet
- Bereich aufgaben
- Bereich detail
- Bereich abrechnungen
- Bereich vertretung
- Bereich akutcheck
- Bereich 0007-vertriebsobjekte-abgeschaltet
- Bereich letzter-kontakt
- Bereich beteiligt
- Bereich person-name
- Bereich rolle-in-akte
- Bereich detail-bottom-persoenlich
- Bereich detail-side-persoenlich

## God Nodes (most connected - your core abstractions)
1. `Beteiligte` - 72 edges
2. `Service` - 71 edges
3. `Glossar Betreuung` - 69 edges
4. `AbrechnungService` - 58 edges
5. `Entwicklungsplan Betreuung-CRM` - 58 edges
6. `BriefService` - 50 edges
7. `Stammblatt` - 45 edges
8. `OnlyofficeService` - 41 edges
9. `EspoCRM 9: Fallstricke in diesem Projekt` - 40 edges
10. `Aktenauszug` - 38 edges

## Surprising Connections (you probably didn't know these)
- `2c.9 Akte drucken / ausgliedern` --implements--> `Uebergabepaket`  [INFERRED]
  docs/plan/entwicklungsplan.md → GLOSSARY.md
- `Ausweis/Befreiung (Objekt)` --references--> `Aufgabe`  [INFERRED]
  docs/adr/0010-stammblatt-als-merkmale-und-objekte.md → GLOSSARY.md
- `EspoCRM Case (Ticket) → Vorgang` --implements--> `Vorgang`  [INFERRED]
  docs/adr/0001-vorgaenge-als-aktenregister.md → GLOSSARY.md
- `EspoCRM Account/Contact → Institution/Kontakt` --implements--> `Institution`  [INFERRED]
  docs/adr/0003-adressbuch-organisation-einheit-ansprechpartner.md → GLOSSARY.md
- `ADR 0001: Vorgänge als Aktenregister, Arbeitsschritte als Aufgaben` --rationale_for--> `Aufgabe`  [INFERRED]
  docs/adr/0001-vorgaenge-als-aktenregister.md → GLOSSARY.md

## Import Cycles
- None detected.

## Hyperedges (group relationships)
- **Adressbuch-Modell Institution/Organisation/Einheit/Ansprechpartner/Privatperson** — glossary_institution, glossary_organisation, glossary_organisationseinheit, glossary_ansprechpartner, glossary_privatperson, docs_adr_0003_adressbuch_organisation_einheit_ansprechpartner_adressbuch_modell [EXTRACTED 1.00]
- **Dienste-Architektur EspoCRM + paperless-ngx + ONLYOFFICE** — readme_paperless_ngx, readme_onlyoffice_docs, docs_adr_0004_paperless_als_archiv_paperless_als_archiv, docs_adr_0005_onlyoffice_als_editor_onlyoffice_als_editor, docs_adr_0006_dienste_in_docker_espocrm_nativ_dienste_docker_espocrm_nativ [EXTRACTED 1.00]
- **Aktenmodell: Person, Vorgang, Aufgabe, Rechtliche Betreuung** — glossary_betreute_person, glossary_vorgang, glossary_aufgabe, glossary_rechtliche_betreuung_vorgang, glossary_berichtspflichten, docs_adr_0001_vorgaenge_als_aktenregister_vorgaenge_als_aktenregister, docs_adr_0002_betreuungsverfahren_als_vorgang_betreuungsverfahren_als_vorgang [INFERRED 0.85]
- **Vergütungsantrag-PDF aus Abrechnung und Abrechnungsvorlage** — src_scripts_verguetungsantrag, src_scripts_verguetungsantrag_fuss [INFERRED 0.85]
- **Automatisch erzeugte Fristen als Aufgaben** — readme_fristen_automatik, readme_genehmigungen, readme_ablauffristen, readme_widerspruchsfrist_webhook, readme_verguetung, readme_registrierung_btog, readme_aufgabe [EXTRACTED 1.00]
- **paperless-Integration (Posteingang, Archiv, Korrespondenten)** — readme_paperless_ngx, readme_posteingang, readme_schriftstuecke_panel, readme_adressbuch_korrespondenten, readme_email_akte, readme_massenscans, readme_widerspruchsfrist_webhook [EXTRACTED 1.00]
- **Finanzverwaltung der Akte** — readme_zahlungen, readme_vermoegen, readme_vermoegensverzeichnis, readme_haushaltsbuch, readme_rechnungslegung [INFERRED 0.85]
- **Betreuungsende: Abschluss, Bestandsliste, Aufbewahrung und Loeschung** — docs_plan_entwicklungsplan_betreuungsende, docs_plan_entwicklungsplan_bestandslisten, docs_plan_entwicklungsplan_loeschkonzept, glossary_aufbewahrung_bis, glossary_loeschprotokoll [INFERRED 0.85]
- **Stammblatt-Datenmodell (Merkmal, Themenkarte, Neuer Stand, Ergebnis)** — glossary_stammblatt, glossary_stammblatt_merkmal, glossary_themenkarte, glossary_neuer_stand, glossary_ergebnis, glossary_angabe [EXTRACTED 1.00]
- **Vermoegenssorge bis zur Rechnungslegung** — glossary_kontobewegung, glossary_kassenbuch, glossary_haushaltsbuch, glossary_rechnungslegung, glossary_vermoegensposten [EXTRACTED 1.00]
- **Berichtsfristen-Automatik in PHP** — docs_plan_2026_12_02_berichtsfristen_in_php_hook_betreuter_berichtsfristen, docs_plan_2026_12_02_berichtsfristen_in_php_hook_task_folgefrist, docs_plan_2026_12_02_berichtsfristen_in_php_berichtsfristen_modul, docs_plan_2026_12_02_berichtsfristen_in_php_fristrechner_plusmonate, docs_plan_2026_12_02_berichtsfristen_in_php_espotest, docs_adr_0009_berichtsfristen_in_php_statt_formel_berichtsfristen_in_php [EXTRACTED 1.00]
- **Stammakte: Merkmal, Themenkarte, Angabe, Ziel, Standardvorgang** — docs_adr_0010_stammblatt_als_merkmale_und_objekte_stammblatt_merkmal, docs_adr_0013_themenkarten_und_angaben_themenkarte, docs_adr_0013_themenkarten_und_angaben_angabe, docs_adr_0014_ziele_und_massnahmen_ziel, docs_adr_0012_standardvorgaenge_standardvorgang_katalog, docs_adr_0011_verlauf_und_aufgabenvorlagen_aufgabenvorlage [INFERRED 0.85]
- **Dokumentausgabe als PDF (ONLYOFFICE, DOCX-Merge, qpdf)** — docs_adr_0005_onlyoffice_als_editor_onlyofficeservice, docs_adr_0005_onlyoffice_als_editor_docx_merge, docs_adr_0015_pdf_formulare_mit_qpdf_qpdf, docs_adr_0015_pdf_formulare_mit_qpdf_formular_vorlage [INFERRED 0.85]

## Communities (242 total, 142 thin omitted)

### Community 0 - "paperless-Anbindung und Korrespondenten"
Cohesion: 0.06
Nodes (13): PostPaperlessWebhook, PaperlessUrl, PaperlessKorrespondent, PaperlessTag, EigeneNamen, PaperlessKorrespondent, EigeneNamen, FristenNachholen (+5 more)

### Community 1 - "Vorlagen-Generator und ICD-Daten"
Cohesion: 0.08
Nodes (36): Angabe (Diagnose, Medikament, Allergie, Hilfsmittel), ICD-10-GM 2026 Diagnosesuche (Daten/icd10gm.json), ADR 0013 Themenkarten und Angaben, akte(), beteiligte_tabelle(), daten_tabelle(), dokument(), erstgespraech_dokument() (+28 more)

### Community 2 - "Posteingang-Dienst"
Cohesion: 0.06
Nodes (9): GetBetreuterSchriftstuecke, GetPaperlessOptionen, GetPosteingang, GetVorgangSchriftstuecke, GetVorgangVorschlag, PostPaperlessOption, PostPaperlessTagsAbgleichen, PostPosteingangZuordnen (+1 more)

### Community 3 - "API-Aktionen Aufgaben und Auswertung"
Cohesion: 0.07
Nodes (16): AufgabenAusVorlage, Auswertung, GetBriefOptionen, GetPosteingangDokument, GetVermoegen, GetVorgangStammdaten, GetWiderspruchsfrist, Loeschung (+8 more)

### Community 4 - "API Angaben, Zahlungen, Abrechnung"
Cohesion: 0.09
Nodes (3): Beteiligte, GetAngabenVorschlaege, GetZahlungen

### Community 5 - "Vergütungsabrechnung"
Cohesion: 0.08
Nodes (7): AbrechnungenAktualisieren, AbrechnungenAktualisieren, Berechnen, AbrechnungenAktualisieren, AbrechnungenAktualisieren, VerguetungFristen, AbrechnungService

### Community 6 - "Entwicklungsplan Phase 2c"
Cohesion: 0.08
Nodes (38): 2c.7 Absenderprofile/Briefkoepfe, 2c.9 Akte drucken / ausgliedern, 14a Auswertungen, 2c.4 Bedingte Textausgabe in Vorlagen, 6 Berichte vorbefuellen, 15 Berichtsfristen in PHP + Testgeruest, 9 Mitwirkungspflichten: Bestandslisten, 8 Betreuungsende (+30 more)

### Community 7 - "Installation und Adressbuch-Namen"
Cohesion: 0.10
Nodes (4): Angabe, Anschrift, EigeneNamen, AfterInstall

### Community 8 - "Hooks Löschsperre, Kontakt, Vertretung"
Cohesion: 0.09
Nodes (7): Loeschsperre, Vertretung, LetzterKontakt, Loeschsperre, LetzterKontakt, Loeschsperre, LetzterKontakt

### Community 9 - "Controller der Objekte"
Cohesion: 0.08
Nodes (18): BetreuungAbrechnung, BetreuungAbrechnungsvorlage, BetreuungAbsenderprofil, BetreuungAngabe, BetreuungAufgabenvorlage, BetreuungBriefvorlage, BetreuungBuchung, BetreuungFormular (+10 more)

### Community 10 - "Glossar Begriffe"
Cohesion: 0.08
Nodes (36): 14c Aenderungsprotokoll, 6a Stammdaten ergaenzen, 14d Vertretung, Abgabe, Abrechnung, Abrechnungsvorlage, Aenderungsprotokoll, Aktennummer (+28 more)

### Community 11 - "Kalender-Abo und Buchhaltung"
Cohesion: 0.10
Nodes (7): KalenderAbo, BetreuungBuchhaltung, BetreuungKalender, BetreuungPaperlessVorschau, BetreuungVcard, KalenderAbo, Vcard

### Community 12 - "Quittung, Paketimport, Vertretung"
Cohesion: 0.10
Nodes (6): Paketimport, {closure#1}(), Vertretung, BetreuungAktenpaket, Aktenpaket, Quittung

### Community 13 - "Ziele und Maßnahmen"
Cohesion: 0.09
Nodes (5): Ziel, Auswahlwerte, {closure#7}(), {closure#2}(), Ziele

### Community 14 - "Fristen und Berichtsdaten"
Cohesion: 0.13
Nodes (5): Fristen, Berichtsdaten, Feldwerte, Genehmigungsfristen, {closure#1}()

### Community 15 - "Beteiligte und Akten-Verlauf"
Cohesion: 0.09
Nodes (3): AktenVerlauf, {closure#3}(), Verlauf

### Community 17 - "Oberfläche: Reiter und Panels"
Cohesion: 0.08
Nodes (21): clientDefs betreuungReiter, ADR 0008 Panel-Anordnung je Benutzer, Preferences.betreuungPanels, betreuung:reiter-leiste, Aufbewahrungsorte als ergänzbare Auswahllisten, Eigene Spalten-Anordnung detail-*-persoenlich, Standardansicht je Feldtyp metadata/fields, Trefferlisten: mousedown + click (+13 more)

### Community 18 - "Paketimport"
Cohesion: 0.11
Nodes (5): {closure#10}(), {closure#2}(), {closure#3}(), {closure#6}(), Paketimport

### Community 19 - "Listenfilter"
Cohesion: 0.12
Nodes (7): Einheiten, Organisationen, Abgeschlossen, Ruhend, TextFilter, Ansprechpartner, Privatpersonen

### Community 20 - "Organisationen und Absendererkennung"
Cohesion: 0.11
Nodes (3): EinheitName, Organisation, AbsenderErkennung

### Community 21 - "Vermögen und Kontobewegungen"
Cohesion: 0.10
Nodes (5): Buchung, Posten, Stand, RechtlicheBetreuung, Vermoegen

### Community 23 - "Anforderungen, Löschkonzept, Haushaltsbuch"
Cohesion: 0.10
Nodes (23): Kontobewegung (BetreuungBuchung), Import CAMT.053/CSV ohne Online-Banking, ADR 0016 Kontobewegungen im CRM, Rechnungslegung als Briefvorlage (rechnung.*), Übergabepaket (vermoegen.json), Feld Aufbewahrung bis, DSGVO Art. 5, 17, ADR 0018 Löschkonzept (+15 more)

### Community 24 - "EspoCRM-Fallstricke"
Cohesion: 0.09
Nodes (22): API-Aktion process(Request): Response, Auswahlwerte schreiben nach custom/Espo/Custom, Berichtsvorlagen-MD5 in createBerichtsvorlagen, bottomPanelsDetail schaltet Panels ein, custom/Espo/Custom schlägt Modul, EspoCRM 9: Fallstricke in diesem Projekt, ensureAuswahlwerte-Migration, Hook-Reihenfolge über static $order (+14 more)

### Community 25 - "Formulare und DOCX-Merge"
Cohesion: 0.12
Nodes (5): Formular, Formulare, {closure#1}(), DocxMerge, {closure#4}()

### Community 27 - "README Funktionen"
Cohesion: 0.11
Nodes (26): Ablauffristen der Themenkarten (betreuungAblauffristen.json), Angaben: Diagnosen (ICD-10-GM 2026), Medikamente, Allergien, Hilfsmittel, Aufgabe (Arbeitsplatz, Frist), Aufgaben aus Vorlage (Aufgabenvorlagen), Betreute Person (Betreuter), tools/dienste/compose.yaml (paperless, ONLYOFFICE, Tika, Gotenberg), Dokument (Absender, Empfänger, Richtung), E-Mail in der Akte (automatische Zuordnung) (+18 more)

### Community 28 - "Aktenpaket und Briefkopf"
Cohesion: 0.08
Nodes (4): {closure#3}(), {closure#9}(), {closure#3}(), {closure#6}()

### Community 29 - "Posteingang-Oberfläche"
Cohesion: 0.22
Nodes (25): afterRender(), applySuggestions(), assign(), auswahlHtml(), createAuswahl(), createOption(), handleError(), ladeAnsprechpartner() (+17 more)

### Community 30 - "ONLYOFFICE-Editor"
Cohesion: 0.16
Nodes (4): GetOnlyofficeEditor, PostOnlyofficeRueckmeldung, BetreuungOnlyofficeDatei, OnlyofficeService

### Community 32 - "Aufgaben-Zuordnung zu Vorgang und Person"
Cohesion: 0.13
Nodes (5): BetreuungsAufgaben, PersonSetzen, VorgangZuordnen, AufgabePerson, VorgangZuordnung

### Community 35 - "Stammblatt-Merkmale"
Cohesion: 0.17
Nodes (5): GetMerkmale, Folgen, Merkmal, Stammblatt, Zeilenbeteiligte

### Community 37 - "Build, ONLYOFFICE, PDF-Formulare"
Cohesion: 0.10
Nodes (20): build.sh script, DOCX-Merge in PHP (Tools/Brief/BriefService), ADR 0005 ONLYOFFICE als Editor und PDF-Wandler, OnlyofficeService (Editor, Speichern, PDF), SuperDoc (Kandidat für Probelauf), host.docker.internal / ALLOW_PRIVATE_IP_ADDRESS, Config betreuungQpdf, Formular-Vorlage mit Feldzuordnung (+12 more)

### Community 38 - "ADRs Vorgänge und Aufgaben"
Cohesion: 0.14
Nodes (17): EspoCRM Case (Ticket) → Vorgang, Feld Betreuungsgericht an der Person (beidseitig abgeglichen), Stammblatt-Merkmal (Objekt), Aufgabenvorlage (Objekt), Verlauf mit gültig ab/bis (Neuer Stand), Rückfluss Aufgabenergebnis in Stammakte, ADR 0011 Verlauf und Aufgabenvorlagen, ADR 0012 Standardvorgänge (+9 more)

### Community 41 - "Bereich Zahlungen"
Cohesion: 0.14
Nodes (4): Zahlung, Finanzblatt, {closure#2}(), Zahlungen

### Community 42 - "Bereich merkmale"
Cohesion: 0.21
Nodes (20): ADR-0014, actionEigenes(), actionRefresh(), afterRender(), angabeNeu(), aufgabe(), beteiligte(), frist() (+12 more)

### Community 43 - "Bereich PersonVerknuepfung"
Cohesion: 0.17
Nodes (4): Organisation, PersonVerknuepfen, PersonVerknuepfen, PersonVerknuepfung

### Community 44 - "Bereich 2026-12-02-berichtsfristen-in-php"
Cohesion: 0.19
Nodes (18): ADR-Verzeichnis docs/adr, Formel beforeSaveCustomScript (bis 1.8), ADR 0009 Berichtsfristen in PHP statt Formel, Marker [betreuung-setup] in eigener Formel, EspoCRM-Workflows (kostenpflichtig, verworfen), Rollback löscht keine Anhangdateien, Tools/Fristen/Berichtsfristen, Berichtsfristen in PHP – Implementation Plan (+10 more)

### Community 45 - "Bereich suchauswahl"
Cohesion: 0.23
Nodes (3): destroy(), init(), Suchauswahl

### Community 46 - "Bereich BriefService"
Cohesion: 0.19
Nodes (3): PostBrief, Absenderprofile, BriefService

### Community 48 - "Bereich entwicklungsplan"
Cohesion: 0.14
Nodes (19): 2b.3b Aufgabenvorlagen, 2b.5 Ausweise und Befreiungen, 2b.7 Erstgespraech und Erstmassnahmen, Phase 2b Erstgespraech und Stammblatt, Platzhalter {{betreuter.<feld>}}, 2b.1 Reiter fuer Feldbereiche + Felder der Person, 2b.3c Standardvorgaenge (27 Themen), 2b.3d Themenkarten (+11 more)

### Community 49 - "Bereich Registrierung"
Cohesion: 0.19
Nodes (3): Registrierung, RegistrierungRueckschreiben, Registrierung

### Community 51 - "Bereich Ablauffristen"
Cohesion: 0.17
Nodes (4): Ablauffristen, Ablauffristen, {closure#1}(), Themen

### Community 54 - "Bereich compose"
Cohesion: 0.11
Nodes (19): PAPERLESS_ADMIN_PASSWORD, PAPERLESS_ADMIN_USER, PAPERLESS_ALLOWED_HOSTS, PAPERLESS_CONSUMER_ENABLE_BARCODES, PAPERLESS_CONSUMER_POLLING_INTERVAL, PAPERLESS_CONSUMER_RECURSIVE, PAPERLESS_DBHOST, PAPERLESS_DBPASS (+11 more)

### Community 55 - "Bereich README"
Cohesion: 0.12
Nodes (18): Abrechnungsvorlagen, Adressbuch = Korrespondenten (paperless), Aufbewahrung und Löschung (Löschprotokoll), Auswertungen (Fallbelastung, Fristeneinhaltung), Bestandslisten (Mitwirkungspflichten), Beteiligte (Rollen in der Akte, betreuungRollen.json), Betreuungsende (Abschlussliste), Export für die Buchhaltung (CSV) (+10 more)

### Community 56 - "Bereich GerichtAbgleichen"
Cohesion: 0.19
Nodes (3): GerichtAbgleichen, GerichtAbgleichen, Betreuungsgericht

### Community 58 - "Bereich Aufbewahrung"
Cohesion: 0.17
Nodes (3): Aufbewahrung, Loeschfristen, Aufbewahrung

### Community 59 - "Bereich CLAUDE"
Cohesion: 0.15
Nodes (10): AfterInstall.php (Installation/Migration), Betreuung – EspoCRM-Erweiterung, Browserprüfung mit tools/browser.mjs und Claude-Admin-Konto, Bauen und installieren (build.sh, php command.php extension), Beispieldaten Musterstadt (tools/demodaten.php), dienste.env (Zugangsdaten), CLAUDE.md – Projektanleitung, EspoCRM 9 (nativ) (+2 more)

### Community 61 - "Bereich Buchungen"
Cohesion: 0.26
Nodes (3): Haushaltsbuch, Buchungen, Rechnungslegung

### Community 64 - "Bereich browser"
Cohesion: 0.15
Nodes (11): beendet, bis(), cache, cdp(), env, fehler, js(), offen (+3 more)

### Community 68 - "Bereich espo-test"
Cohesion: 0.19
Nodes (3): {closure#1}(), {closure#2}(), EspoTest

### Community 72 - "Bereich GLOSSARY"
Cohesion: 0.20
Nodes (12): EspoCRM Account/Contact → Institution/Kontakt, Adressbuch als paperless-Korrespondenten, 9b Regelmaessige Zahlungen, Absender / Empfaenger, Adressbuch, Ansprechpartner, Folgezahlung, Institution (+4 more)

### Community 73 - "Bereich README"
Cohesion: 0.15
Nodes (14): Absenderprofile (Briefkopf und Logo), Änderungsprotokoll (Audit, Verlauf), Briefvorlagen (Word/DIN 5008, Rückfragen, bedingte Bausteine), Haushaltsbuch, Kassenbuch, Kontoauszug-Import (CAMT.053), PDF-Formulare (Feldzuordnung), Platzhalter in Briefvorlagen ({{...}}), qpdf (PDF-Formulare), Rechnungslegung (§ 1865 BGB) (+6 more)

### Community 74 - "Bereich modal"
Cohesion: 0.25
Nodes (11): actionAlsEmail(), actionErstellen(), afterRender(), antworten(), empfaengerAnlegen(), empfaengerHtml(), erstellen(), fehler() (+3 more)

### Community 78 - "Bereich 0014-ziele-und-massnahmen"
Cohesion: 0.21
Nodes (11): Ausweis/Befreiung (Objekt), Stammblatt-Katalog in Metadaten, ADR 0010 Stammblatt: Felder, Merkmale, Objekte, Themenkarte je Stammblatt-Zeile, Maßnahmen als Aufgaben mit Unterstützungsform, Platzhalter ziele.* für Berichte § 1863 BGB, Unterstützungsform (Unterstützung vor Vertretung, § 1821 BGB), Ziel (Objekt mit Stand) (+3 more)

### Community 81 - "Bereich reiter-test"
Cohesion: 0.17
Nodes (7): ADR-0013, fs, haupt, mitte, mods, seite, v

### Community 82 - "Bereich buchungen"
Cohesion: 0.38
Nodes (11): actionRefresh(), afterRender(), beleg(), importieren(), kassenFormular(), kategorieWaehlen(), laden(), quittung() (+3 more)

### Community 93 - "Bereich vermoegen"
Cohesion: 0.40
Nodes (9): actionNeu(), actionRefresh(), afterRender(), laden(), setup(), standErfassen(), tabelle(), zeige() (+1 more)

### Community 94 - "Bereich beteiligung"
Cohesion: 0.33
Nodes (8): actionEntfernen(), actionSpeichern(), afterRender(), artenZurRolle(), senden(), waehle(), zeigeNachweise(), zeigeWahl()

### Community 95 - "Bereich bezuege"
Cohesion: 0.29
Nodes (6): actionAlleUmschalten(), actionRefresh(), afterRender(), laden(), setup(), zeigen()

### Community 99 - "Bereich compose"
Cohesion: 0.20
Nodes (9): name, image, restart, volumes, services, paperless-redis, tika, image (+1 more)

### Community 100 - "Bereich compose"
Cohesion: 0.20
Nodes (10): ALLOW_PRIVATE_IP_ADDRESS, JWT_ENABLED, JWT_SECRET, environment, extra_hosts, image, ports, restart (+2 more)

### Community 101 - "Bereich sicherung"
Cohesion: 0.47
Nodes (9): db_name(), db_optionen(), dc(), die(), einrichten(), log(), pruefen(), sicherung.sh script (+1 more)

### Community 102 - "Bereich GLOSSARY"
Cohesion: 0.25
Nodes (9): Hibiscus (Jameica) Banking extern, 11a Kassenbuch, 10 Konten und Vermoegenswerte, 11 Rechnungslegung vorbereiten, Haushaltsbuch, Kassenbuch, Kontobewegung, Rechnungslegung (+1 more)

### Community 106 - "Bereich zahlungen"
Cohesion: 0.44
Nodes (8): actionNeu(), actionRefresh(), afterRender(), laden(), setup(), tabelle(), zeige(), zeile()

### Community 107 - "Bereich aufgaben-aus-vorlage"
Cohesion: 0.33
Nodes (6): actionAnlegen(), afterRender(), anlegen(), ADR-0001, waehle(), zeige()

### Community 108 - "Bereich dokumente"
Cohesion: 0.39
Nodes (7): actionRefresh(), actionVerknuepfen(), afterRender(), laden(), loesen(), setup(), zeige()

### Community 109 - "Bereich unterwegs"
Cohesion: 0.47
Nodes (7): afterRender(), hochladen(), kontaktFormular(), ladePerson(), suche(), zeigePerson(), zeigeSuche()

### Community 116 - "Bereich GLOSSARY"
Cohesion: 0.32
Nodes (7): Betreute Personen als paperless-Tags (Regex Name/Aktenzeichen), paperless-Löschung per Personen-Tag, paperless bulk_edit delete läuft im Hintergrund, Betreute Person, Dokument, Fassung, Posteingang

### Community 119 - "Bereich auswertung"
Cohesion: 0.46
Nodes (6): afterRender(), csv(), laden(), tabelle(), waehle(), zeige()

### Community 120 - "Bereich modal"
Cohesion: 0.36
Nodes (4): actionAnzeigen(), actionDrucken(), tabelle(), zeige()

### Community 121 - "Bereich panels-anordnen"
Cohesion: 0.39
Nodes (6): actionSpeichern(), actionZuruecksetzen(), afterRender(), aktion(), speichere(), zeige()

### Community 123 - "Bereich manifest"
Cohesion: 0.25
Nodes (7): acceptableVersions, author, description, name, php, releaseDate, version

### Community 124 - "Bereich verguetungsantrag"
Cohesion: 0.29
Nodes (8): PDF-Vorlage Vergütungsantrag (Text), Rechnung und Antrag Vergütung §§ 7-9, 14 VBVG (Zweig Beruf), Briefkopf (Absender, Gerichtsanschrift, Rechnungsnummer/ENTWURF), Antrag Aufwandspauschale (Zweig art = Ehrenamt), PDF-Vorlage Vergütungsantrag (Fußzeile), Positionen-Tabelle (Monat, Aufenthalt, Vermögen, Pauschale), Summen (Rechnungsbetrag, Staatskasse § 1880 BGB, betreute Person), Vorlagen-Marker betreuung-vorlage:3

### Community 125 - "Bereich compose"
Cohesion: 0.25
Nodes (8): POSTGRES_DB, POSTGRES_PASSWORD, POSTGRES_USER, environment, image, restart, volumes, paperless-db

### Community 126 - "Bereich install-dienste-macos"
Cohesion: 0.46
Nodes (6): dc(), die(), log(), install-dienste-macos.sh script, warn(), warte()

### Community 127 - "Bereich vorgaenge-aus-stammdaten"
Cohesion: 0.38
Nodes (4): ADR-0012, afterRender(), zeige(), zeile()

### Community 128 - "Bereich 0017-ebo-ausserhalb-des-crm"
Cohesion: 0.38
Nodes (7): eBO (besonderes elektronisches Bürger- und Organisationenpostfach), ADR 0017 eBO bleibt außerhalb des CRM, Governikus COM Vibilia REST, Mein Justizpostfach (MJP), OSCI/EGVP-Drittprodukt-Registrierung, xjustiz_nachricht.xml, EGVP/beBPo/XJustiz außerhalb

### Community 130 - "Bereich ansprechpartner"
Cohesion: 0.48
Nodes (6): actionNeu(), actionRefresh(), afterRender(), laden(), setup(), zeige()

### Community 131 - "Bereich stammdaten"
Cohesion: 0.57
Nodes (6): actionRefresh(), afterRender(), laden(), setup(), stand(), zeige()

### Community 132 - "Bereich link-parent"
Cohesion: 0.52
Nodes (6): actionClearLink(), afterRender(), art(), getMandatorySelectAttributeList(), neuAnlegen(), plusZeigen()

### Community 133 - "Bereich paket-einspielen"
Cohesion: 0.43
Nodes (4): afterRender(), hochladen(), status(), zeige()

### Community 134 - "Bereich serienbrief"
Cohesion: 0.38
Nodes (3): actionErstellen(), actionVorschau(), wert()

### Community 138 - "Bereich compose"
Cohesion: 0.29
Nodes (7): depends_on, extra_hosts, image, ports, restart, volumes, paperless

### Community 139 - "Bereich compose"
Cohesion: 0.29
Nodes (7): volumes, onlyoffice-data, onlyoffice-logs, paperless-data, paperless-db, paperless-media, paperless-redis

### Community 140 - "Bereich loeschung"
Cohesion: 0.40
Nodes (3): ADR-0018, afterRender(), zeige()

### Community 141 - "Bereich GLOSSARY"
Cohesion: 0.33
Nodes (6): 6b/2b.3 Rollen in der Akte, 13c Serienbrief, Beteiligte, Notfallkontakt, Rolle in der Akte, Serienbrief

### Community 144 - "Bereich haushaltsbuch"
Cohesion: 0.53
Nodes (5): actionRefresh(), afterRender(), laden(), setup(), zeige()

### Community 145 - "Bereich schriftstuecke"
Cohesion: 0.53
Nodes (5): actionRefresh(), afterRender(), load(), setup(), show()

### Community 146 - "Bereich erstgespraech"
Cohesion: 0.47
Nodes (3): feld(), inhalt(), setup()

### Community 152 - "Bereich install-espocrm-macos"
Cohesion: 0.60
Nodes (5): cron_einrichten(), die(), log(), install-espocrm-macos.sh script, warn()

### Community 153 - "Bereich name"
Cohesion: 0.80
Nodes (4): afterRender(), suchen(), taste(), waehlen()

### Community 155 - "Bereich fristen"
Cohesion: 0.70
Nodes (4): actionRefresh(), afterRender(), load(), show()

### Community 156 - "Bereich enum"
Cohesion: 0.60
Nodes (3): afterRender(), istErweiterbar(), wertAnlegen()

### Community 157 - "Bereich email-offen"
Cohesion: 0.60
Nodes (3): afterRender(), laden(), zuordnen()

### Community 159 - "Bereich kalender-abo"
Cohesion: 0.60
Nodes (3): afterRender(), senden(), zeige()

### Community 160 - "Bereich akte"
Cohesion: 0.80
Nodes (4): actionRefresh(), afterRender(), laden(), neuerStand()

### Community 161 - "Bereich aufgaben"
Cohesion: 0.60
Nodes (4): actionRefresh(), afterRender(), laden(), setup()

### Community 162 - "Bereich vorlagen"
Cohesion: 0.60
Nodes (3): afterRender(), platzhalter(), zeige()

### Community 170 - "Bereich betreuungsdaten"
Cohesion: 0.83
Nodes (3): afterRender(), load(), setup()

### Community 180 - "Bereich compose"
Cohesion: 0.50
Nodes (4): command, image, restart, gotenberg

### Community 182 - "Bereich README"
Cohesion: 1.00
Nodes (3): Rollen Betreuer/in, Büro/Verwaltung, Nur lesen, Panel Schriftstücke, Vertretung (Team-Mitgliedschaft auf Zeit)

## Knowledge Gaps
- **76 isolated node(s):** `host.docker.internal / ALLOW_PRIVATE_IP_ADDRESS`, `Rechnung und Antrag Vergütung §§ 7-9, 14 VBVG (Zweig Beruf)`, `Briefkopf (Absender, Gerichtsanschrift, Rechnungsnummer/ENTWURF)`, `Antrag Aufwandspauschale (Zweig art = Ehrenamt)`, `Positionen-Tabelle (Monat, Aufenthalt, Vermögen, Pauschale)` (+71 more)
  These have ≤1 connection - possible missing edges or undocumented components. (Counts symbols only; 897 node(s) total have ≤1 connection when file, concept and rationale nodes are included.)
- **142 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `paperless-ngx` connect `README Funktionen` to `Bereich 0017-ebo-ausserhalb-des-crm`, `Build, ONLYOFFICE, PDF-Formulare`, `Bereich GLOSSARY`, `Bereich README`, `Bereich README`, `Anforderungen, Löschkonzept, Haushaltsbuch`, `Bereich CLAUDE`?**
  _High betweenness centrality (0.144) - this node is a cross-community bridge._
- **What connects `host.docker.internal / ALLOW_PRIVATE_IP_ADDRESS`, `Rechnung und Antrag Vergütung §§ 7-9, 14 VBVG (Zweig Beruf)`, `Briefkopf (Absender, Gerichtsanschrift, Rechnungsnummer/ENTWURF)` to the rest of the system?**
  _76 weakly-connected nodes found - possible documentation gaps or missing edges._
- **Should `paperless-Anbindung und Korrespondenten` be split into smaller, more focused modules?**
  _Cohesion score 0.05981981981981982 - nodes in this community are weakly interconnected._
- **Why does `Fristen-Automatik (Berichtsfristen)` connect `README Funktionen` to `Bereich README`, `Bereich README`?**
  _High betweenness centrality (0.112) - this node is a cross-community bridge._
- **Should `Vorlagen-Generator und ICD-Daten` be split into smaller, more focused modules?**
  _Cohesion score 0.08404294705664568 - nodes in this community are weakly interconnected._
- **Why does `Rollen Betreuer/in, Büro/Verwaltung, Nur lesen` connect `Bereich README` to `AfterInstall-Migrationen`?**
  _High betweenness centrality (0.075) - this node is a cross-community bridge._
- **Should `Posteingang-Dienst` be split into smaller, more focused modules?**
  _Cohesion score 0.061955965181771634 - nodes in this community are weakly interconnected._