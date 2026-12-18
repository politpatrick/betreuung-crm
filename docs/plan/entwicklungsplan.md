# Entwicklungsplan Betreuung-CRM (Stand 1.71.0, 14.12.2026)

Review des Setups auf Funktionalität und Produktivität für rechtliche Betreuer:innen. Grundlage: Funktionsumfang laut
README und Wissensgraph (`graphify-out/`), Pflichten aus §§ 1821, 1831, 1835, 1863–1872 BGB, §§ 329 ff. FamFG, BtOG
(Lexikon Betreuungsrecht). Jeder Punkt hat ein **Prüfkriterium**; erledigte Punkte hier abhaken und ins README übernehmen.

## 1. Bewertung

| Bereich | Stand | Bewertung |
|---|---|---|
| Akte (Person, Vorgang als Aktenregister, Aufgaben) | Vorgänge je Thema, Aufgaben an Vorgängen, Bezüge an Institutionen/Kontakten, Suchfelder mit „+“ | stark |
| Fristen und Berichtspflichten | Vermögensverzeichnis, Anfangs-/Jahresbericht, Rechnungslegung, Überprüfung, Folgefristen, Widerspruchsfristen aus Bescheiden | stark |
| Posteingang und Archiv | paperless mit OCR, Person/Absender/Vorgang/Frist vorgeschlagen, Massenscans mit Trennblatt | stark |
| Briefe und Berichte | Word-Vorlagen mit Platzhaltern, Berichte nach § 1863 BGB, ONLYOFFICE, Ablage als PDF | gut – Berichte noch leer statt vorbefüllt |
| Vergütung | VBVG-Pauschalen, Quartale, PDF-Antrag, Ausschlussfrist | stark |
| Adressbuch | Organisation/Einheit/Ansprechpartner, Post-/Hausanschrift, Absendererkennung | stark |
| **Persönliche Kontakte** (§ 1821 Abs. 5, § 1863 Abs. 3 Nr. 1 BGB) | Termine/Anrufe vorhanden, aber ungenutzt (0 Einträge), kein Kontaktnachweis je Person | **Lücke** |
| **Genehmigungen und Unterbringung** (§§ 1831, 1848 ff. BGB, § 329 FamFG) | nur Aufgabenart „Genehmigung Betreuungsgericht“, kein Ablaufdatum | **Lücke** |
| **Betreuungsende** (§ 1863 Abs. 4, § 1872 BGB) | Schlussbericht-Vorlage vorhanden, kein Ablauf beim Beenden | **Lücke** |
| **Vermögenssorge** (§§ 1835, 1865 BGB) | Fristen ja, Inhalte (Konten, Einnahmen/Ausgaben) nicht | **Lücke** |
| **Registrierung** (BtOG: halbjährliche Meldung der Betreuungen an die Stammbehörde) | keine Liste/Export | **Lücke** |
| Datenschutz und Betrieb (Gesundheitsdaten, Art. 9 DSGVO) | Team-Rechte in EspoCRM; keine Sicherung, kein 2. Faktor, paperless ohne Besitzerrechte | **Risiko** |
| Technik | siehe Abschnitt 3 (Architektur-Review) | wartbar; Fristen-Regeln und Posteingang sind die Engstellen |

## 2. Plan

Reihenfolge nach Risiko und Alltagsnutzen. Umfang: S = bis ½ Tag, M = 1–2 Tage, L = mehrere Tage.
**Grundsatz: Bordmittel vor Eigenbau.** Geprüft an den installierten Versionen (2026-12-02): EspoCRM 10.1.4,
paperless-ngx 3.5.1, ONLYOFFICE Docs 10.0.0. Je Punkt steht, was die Programme schon können.

| Punkt | Bordmittel | Eigenbau bleibt |
|---|---|---|
| 1 Sicherung | paperless `document_exporter` | Datenbank/Uploads EspoCRM, Zeitplan, Wiederherstellung |
| 2 Zugang | EspoCRM 2-Faktor (TOTP, eingebaut, derzeit aus), Rollen/strenger ACL-Modus; paperless Besitzer, Gruppen, Objektrechte, Workflows setzen Rechte beim Einlesen | nur Einstellungen, kein Code |
| 4 Persönliche Kontakte | EspoCRM *Termin* (Meeting) und *Anruf* (Call) mit Person als Bezug, Kalender | Felder Kontaktart/Anlass, Panel „letzter Kontakt“, Warnfrist |
| 5 Fristen-Cockpit | EspoCRM-Dashlets (Aufgaben, Kalender, Listen mit gespeicherten Filtern) | ggf. ein Dashlet „ohne Kontakt“ |
| 6 Berichte | ONLYOFFICE-Editor; EspoCRM-PDF-Vorlagen (nicht für Word) | Platzhalter in `BriefService` |
| 9 Bestandslisten | EspoCRM-Listenexport (CSV/XLSX) | Stichtags- und Zeitraumlogik (Beginn/Ende), PDF, Aufgabe |
| 11 Rechnungslegung | ONLYOFFICE-Tabelle (xlsx-Vorlage mit Formeln, Kontoauszug als CSV einfügen) | erst Vorlage probieren, Import nur bei Bedarf |
| 12 E-Mail | paperless-Mailkonten und -regeln (Anhänge einlesen, Tag „Posteingang“); EspoCRM-Gruppenpostfach für den Mailtext | nur Einrichtung |
| 13 Hausbesuche | EspoCRM-Kalender, Termine mit Ort, mobile Weboberfläche | – |
| Genehmigung, Betreuungsende | – | eigenes Objekt bzw. Ablauf (keine Entsprechung in den Programmen) |

Nicht vorhanden in EspoCRM ohne kostenpflichtiges Zusatzpaket: Berichte (Reports) und Workflows – darum bleiben
Fristen-Regeln PHP-Hooks.

### Phase 1 – Sicherheit und Betrieb (zuerst)

1. **Sicherung** (M): Skript `tools/sicherung.sh` – EspoCRM-Datenbank, `data/upload`, paperless-Export
   (`document_exporter`), ONLYOFFICE nicht nötig; täglich per launchd, Aufbewahrung 30 Tage, Wiederherstellung dokumentiert.
   *Prüfkriterium:* Wiederherstellung auf frischer Testinstanz ergibt dieselben Personen, Dokumente und PDFs.
   **Stand 2026-12-02:** `tools/sicherung.sh` mit `--pruefen` (Prüf-Datenbank, Anhangsdateien, paperless-Zählung) und
   täglich per launchd eingerichtet. Offen: externes Ziel (vorerst `~/Betreuung-Sicherung` auf derselben Platte) und
   eine vollständige Wiederherstellung von paperless in eine leere Instanz (`document_importer`).
   **Stand 2026-12-14 (ADR 0021):** jede Sicherung mit age verschlüsselt (nur öffentlicher Schlüssel auf dem Rechner,
   privater mit Passphrase auf dem Stick), kein Klartext auf der Platte, Ziel Pflicht und außerhalb des Rechners
   (Fehler und Mitteilung, sonst nachgeholt beim Einhängen). `tools/wiederherstellung.sh --test` spielt eine Sicherung in
   eine leere, getrennte Testinstanz (EspoCRM samt Uploads und Konfiguration, paperless, Pocket ID) und prüft sie –
   bestanden am 14.12.2026 mit Wegwerfschlüssel und mit Passphrase-Schlüssel auf einem Plattenabbild; im Browser
   geprüft (Anmeldung, Beispielperson, Dokumente). Dabei gefunden: paperless exportiert keine API-Tokens.
   Test `tests/sicherung-test.sh`. **Offen, wartet auf den Nutzer:** echtes Ziel (USB-SSD oder NAS) und
   `--schluessel`/`--einrichten`; bis dahin meldet die alte tägliche Sicherung (Ziel `~/Betreuung-Sicherung`) jeden
   Tag „dieselbe Platte“. Danach die 14 unverschlüsselten Sicherungen in `~/Betreuung-Sicherung` löschen.
2. **Zugang absichern** (S, nur Einstellungen): 2-Faktor-Anmeldung (TOTP, in EspoCRM eingebaut) für alle, strenger ACL-Modus, Rollen um
   die übrigen Bereiche ergänzt; paperless-Konten mit Besitzerrechten oder nur für Vollzugriff.
   *Prüfkriterium:* Rolle „Nur lesen“ sieht keine fremden Teams, Anmeldung ohne zweiten Faktor scheitert.
   **Erledigt in 1.64.0:**
   - Rollen regeln alle 38 Bereiche mit Rechteprüfung (ergänzt: Löschungen, Kalender, E-Mail-/PDF-Vorlagen,
     Wissensdatenbank, Teams, Benutzer, Arbeitszeitkalender, globaler Verlauf, Import). Strenger Rechtemodus an.
   - Zwei-Faktor (TOTP) Pflicht für Passwort-Anmeldungen; Pocket ID (Passkey) überspringt den zweiten Schritt.
   - nginx nur auf `127.0.0.1`/`[::1]` (vorher im ganzen WLAN erreichbar, ohne Verschlüsselung); Container erreichen
     EspoCRM weiter über `host.docker.internal`. Installationsskript ebenso.
   - Geprüft: `tests/zugang-test.php` (Rollen vollständig, „Nur lesen“ nur eigenes Team, Einstellungen); Prüfkonto
     meldet sich mit Passwort und Code an; aus dem WLAN keine Verbindung mehr, paperless/ONLYOFFICE → CRM weiter 200.
   - Offen: paperless-Konto `admin` – Zwei-Faktor im eigenen Profil einschalten (Nutzer).
3. **Testdaten sauber** (S): Hilfsfunktion für Testskripte, die Institutionen/Kontakte samt paperless-Korrespondent
   entfernt; Prüfung „Korrespondenten ohne Gegenstück“ als Admin-Aktion.
   *Prüfkriterium:* nach jedem Test 0 Reste in EspoCRM und paperless.
   **Stand 2026-12-02:** gelöst durch das Testgerüst `tests/lib/espo-test.php` (Transaktion, zurückgerollt, paperless aus);
   eine Admin-Prüfung „Korrespondenten ohne Gegenstück“ nur bei Bedarf.

### Phase 2 – größter Alltagsnutzen

4. **Persönliche Kontakte** (M; Begriff im Glossar): auf EspoCRM-*Termin* und -*Anruf* aufbauen (Bezug „Betreute
   Person“ ist dort schon erlaubt), ergänzt um Kontaktart (Hausbesuch, Büro, Klinik/Heim, Telefon, Video, schriftlich), Anlass, besprochene Entscheidungen, Wünsche; Schnellerfassung an der Person; Panel
   „Letzter persönlicher Kontakt“ mit Warnung nach einstellbarer Frist. **Jede Kontaktart setzt die Warnung zurück**
   (Entscheidung 2026-12-02), auch Telefon, Video und Schriftliches.
   *Prüfkriterium:* Jahresbericht Abschnitt 6.1 lässt sich vollständig aus der Liste füllen.
   **Erledigt in 1.9.3:** Kontaktart am Termin, „Letzter persönlicher Kontakt“ an der Person (Termine und Anrufe an
   Person und Vorgängen), Warnung rot nach 3 Monaten (Config). Die Liste für den Bericht kommt mit Punkt 6.
5. **Fristen-Cockpit** (S): zuerst aus EspoCRM-Dashlets und gespeicherten Filtern zusammenstellen; eigenes Dashlet nur für
   „Personen ohne Kontakt“. Inhalt: – überfällig, nächste 14 Tage, Berichte je Person mit Status,
   Personen ohne Kontakt; Filter je Betreuer:in/Team.
   *Prüfkriterium:* Montagmorgen in einer Ansicht erkennbar, was diese Woche fällig ist.
   **Erledigt in 1.62.0:** Dashlet **„Fristen-Cockpit“** (`Tools/Cockpit/Cockpit`, Route `Betreuung/cockpit`) oben auf
   der Startseite mit vier Spalten: überfällig, nächste 14 Tage, Berichte je aktiver Person mit Status (überfällig,
   keine Frist, bald, geplant) und ohne persönlichen Kontakt seit der Warnfrist (Einstellung, Vorgabe 3 Monate);
   Umfang Meine/Team/Alle, nur Lesbares. Bestand: einmal oben in den Standard und in Dashboards der Erweiterung
   (Migration `Cockpit`, Merker `betreuungCockpitDashlet`). Geprüft: `tests/cockpit-test.php`; im Browser hell/dunkel,
   Desktop/Handy.
   **1.63.0 (Wunsch des Nutzers):** Cockpit allein auf der Startseite und ohne Scrollen – dazu **Termine** (heute bis
   7 Tage) und **E-Mails** (ungelesen, ohne Akte); sechs Kacheln in drei Spalten, je höchstens fünf Einträge. Die
   Standardkacheln Aufgaben, Vorgänge, Kalender, E-Mails entfallen (Merker `betreuungCockpitAllein`, eigene Kacheln
   bleiben darunter). Höhe 3,75 (EspoCRM rechnet eine Einheit als vier Rasterzeilen à ca. 46 px).
   **1.65.0 (Rückmeldung des Nutzers, scrollte auf seinem Bildschirm noch):** sechs eigene flache Panels
   (Dashlets `BetreuungUeberfaellig` … `BetreuungEmails`, Höhe 1, je zwei nebeneinander), jedes zeigt so viele
   Einträge, wie hineinpassen; geprüft bei 1280×700 und 1440×900 ohne Scrollen. Migration Schritt 3
   (`betreuungCockpitPanels`). Dazu **Farbschema** je Bereich aus Apples Systemfarben in den Metadaten
   (`clientDefs.<Bereich>.color`, Test `farbschema-test`) und Umschalter ohne Häkchen.
6. **Berichte vorbefüllen** (M): Neue Platzhalter `{{berichtszeitraum}}`, `{{betreuter.aufgabenkreise}}`,
   `{{betreuter.einwilligungsvorbehalt}}`, `{{betreuter.bestelltAm}}` und Listen-Platzhalter (Kontakte im Zeitraum,
   offene/abgeschlossene Vorgänge, erledigte Aufgaben, Ziele aus dem letzten Bericht); Berichtszeitraum aus letzter
   erledigter Berichtsaufgabe.
   *Prüfkriterium:* Ein Jahresbericht enthält ohne Abtippen Kopfdaten, Kontaktliste und Vorgangsübersicht.
   **Erledigt in 1.9.4** (Platzhalter in `Tools/Brief/Berichtsdaten`; unveränderte Berichtsvorlagen werden bei der
   Installation ersetzt). Offen: „Ziele aus dem letzten Bericht“ – setzt voraus, dass Berichte strukturiert vorliegen.

6a. **Stammdaten ergänzen** (S–M): Status „Ruhend“ und „Archiviert“ (neben Aufgehoben/Abgegeben/Verstorben),
    interne Aktennummer (EspoCRM-Autonummer), Staatsangehörigkeit, Familienstand, Sterbedatum, Betreuungsart
    (vorläufig, endgültig, Verhinderung), Biografie; Panel Gesundheit/Soziales: Pflegegrad, GdB, Merkzeichen,
    Hilfsmittel, Diagnosen mit ICD-10-Kode – nur für das Team der Person sichtbar.
    *Prüfkriterium:* Personenmaske enthält alle Felder, Rolle „Nur lesen“ fremder Teams sieht Gesundheitsdaten nicht.
    **Erledigt in 1.9.2** (Status „Beendet“ → „Aufgehoben“ gleich mit umgestellt; Sichtbarkeit über die Team-Rechte der
    Person). Frist zur vorläufigen Bestellung folgt mit Punkt 7.
6b. **Rollen in der Akte** (M): Rolle an der Verknüpfung Person↔Institution/Kontakt („Hausarzt“, „Heimverwaltung“,
    „zuständiges Jobcenter“), Liste mit Telefon und E-Mail an der Person. Begriff vorher klären: das vorhandene
    Kontaktfeld *Rolle* ist die allgemeine Rolle des Kontakts, nicht die Rolle in einer bestimmten Akte.
    *Prüfkriterium:* Derselbe Arzt kann bei zwei Personen unterschiedliche Rollen haben.
    **Aufgegangen in 2b.3** (mit Aktenzeichen, Notfallkontakt, informiert am).

### Phase 2b – Erstgespräch und Stammblatt (Vorlage des Nutzers, Dezember 2026)

Quelle: Formular „Erstgespräch und Stammblatt Betreuung“ (Teil A Erstgespräch, Teil B Stammblatt B1–B13, Teil C
Erstmaßnahmen und Fristen, Notfallübersicht). Ziel: **alles in der Oberfläche der Person erfassen**, nach Themen auf
Reiter verteilt, und **jede Angabe in jeder Vorlage abrufbar** – das Formular selbst wird zur vorbefüllten Vorlage.
Grundsatzentscheidung in [ADR 0010](../adr/0010-stammblatt-als-merkmale-und-objekte.md).

**Abbildung der Formularteile**

| Formular | Abbildung | Stand |
|---|---|---|
| A1 Eckdaten (Gericht, Az., Bestellung, Überprüfung, Aufgabenbereiche, EV) | Felder der Person, Fristen | vorhanden |
| A1 Verständigung | neue Felder *Verständigung* (Leichte Sprache, Dolmetschen, Hör-/Sehhilfe, Unterstützte Kommunikation), *Sprache* | neu |
| A1 Datum, Ort, Anwesende; A5 Eindruck | persönlicher Kontakt (Termin) mit Kontaktart **Erstgespräch** | Kontaktart neu |
| A2 Ankommen | nur in der Vorlage „Erstgespräch“ (Ablauf, keine Daten) | Vorlage |
| A3 Sicht der Person (§ 1821 Abs. 2) | acht Textfelder „Sicht der Person“ – fließen in Bericht 5.1 | neu |
| A4 Akutcheck | Feld *Akuter Handlungsbedarf* (Themenliste); je neu angekreuztem Thema eine Aufgabe „Akut: …“ (3 Tage) | neu |
| A5 Absprachen | Felder Erreichbarkeit/Kontaktform, Kontaktvereinbarung, „übernimmt selbst“; „erledige ich“ = Aufgaben, „nächster Termin“ = Termin | neu |
| B1 Basisdaten | neue Felder Geburtsname, Geburtsort, tatsächlicher Aufenthalt, Kinder, Kranken-/Rentenversicherungsnr., Steuer-ID, Religion (nur bei Bedarf); **Ausweise und Aufenthaltstitel → Objekt „Ausweis/Befreiung“** | neu |
| B1a Betreuungsverfahren | Felder Richter/in, Rechtspfleger/in, Verfahrenspfleger/in, Vorbetreuung, Gutachten/Sozialbericht (Datum), Betreuerausweis am; Betreuungsbehörde/-verein als Institution mit Rolle (B-Rollen) | neu |
| B2–B5, B10, B11 Matrix (Ist-Stand · Ressourcen · Wunsch · Ziel · Quelle/Status) | **Objekt „Stammblatt-Merkmal“** mit festem Katalog je Bereich; Panel je Bereich im passenden Reiter | neu |
| B4 notfallrelevant | Felder Medikamente, Allergien, Notfalldiagnosen; vorhandene Pflegegrad, GdB, Merkzeichen, Hilfsmittel, Diagnosen bleiben | teils neu |
| B5 Wohnen (Typisiertes) | Wohnform vorhanden; neu: Schlüssel/Hausnotruf, Haustiere | teils neu |
| B6 Einkommen, Sozialleistungen | regelmäßige Zahlungen (Einnahmen) mit **Kategorie**; offene Anträge = Vorgänge; Aktenzeichen der Leistungsträger = **Aktenzeichen an der Rolle** | erweitert |
| B7 Konten und Vermögen | Vermögensposten; neu: *Zugriff/Vollmachten*, *P-Konto* | erweitert |
| B7a Monatliche Einnahmen/Ausgaben | Zahlungen; neu: *Kategorie*, *Zahlweg*, *Fälligkeit* | erweitert |
| B7b Befreiungen und Ermäßigungen | Objekt **„Ausweis/Befreiung“** (Art, Nummer, gültig bis, ausstellende Stelle, Nachweis) mit Aufgabe „Verlängerung beantragen“ 8 Wochen vorher | neu |
| B7c Sicherung des Vermögens | Aufgaben bei Bestellung, wenn Vermögenssorge angeordnet (Saldenbestätigungen, Vollmachten, Daueraufträge, Sperrvereinbarung § 1845, auffällige Überweisungen); Ergebnis im Aufgabentext | neu (Erstfristen) |
| B8 Schulden | Vermögensposten „Verbindlichkeit“; neu: *Titel/Pfändung*, *Rate*, *nächster Schritt*; Feld *Schuldnerberatung* an der Person | erweitert |
| B9 Versicherungen und Verträge | Zahlungen (Ausgabe) mit Kategorie Versicherung/Vertrag; neu: *Vertragsnummer*, *Kündigungsfrist*, *behalten/prüfen/kündigen* | erweitert |
| B10 Behörden und Rechtliches | Rollen in der Akte (Institutionen/Kontakte) + Merkmale; Verfahren = Vorgänge | erweitert |
| B11 Vorsorge, Digitales, Post | Felder Vorsorgevollmacht, Patientenverfügung (je Status + Aufbewahrungsort), Testament, Bestattungswünsche, Organspende, Online-Konten (ohne Passwörter), Umgang mit Post | neu |
| B12 Betreuungsziele, B13 Eigene Besorgung stärken (§ 1821 Abs. 6) | Objekt **„Ziel“** (Art Betreuungsziel/Fähigkeit stärken; Wunsch, Ziel, durchgeführt, beabsichtigt, wer, bis wann, Sicht der Person, Status) – fließt in Bericht 5.1–5.3 | neu |
| C1 Informierte Stellen | **Rolle in der Akte** (Punkt 6b) mit *informiert am*, *Rückmeldung am*; Wiedervorlage = Aufgabe | neu |
| C2 Genehmigungsbedarf | Objekt Genehmigung | vorhanden |
| C3 Fristen | Aufgaben/Fristen | vorhanden |
| Notfallübersicht | Vorlage aus Feldern + Rollen (Notfallkontakt, Hausarzt, Krankenkasse, Pflegedienst) | Vorlage |

**Platzhalter für alle Vorlagen:** Jedes Feld der Person steht automatisch als `{{betreuter.<feld>}}` bereit (Auswahl
übersetzt, Datum deutsch, Mehrfachauswahl mit Komma, ja/nein, Verknüpfung mit Namen); Listen (Merkmale je Bereich,
Ziele, Ausweise, Rollen, Zahlungen nach Kategorie, Vermögen, Schulden) als wiederholte Tabellenzeilen. Eine
Platzhalter-Übersicht im README bzw. als Knopf im Briefdialog.

**Auswirkungen auf Bestehendes**
- **Reiter** neu geschnitten: *Allgemein* (Person, Betreuung/Verfahren, Zuständig) · *Person & Wünsche* (Sicht der
  Person, Absprachen, Verständigung, Biografie/Soziales, Ziele) · *Gesundheit & Vorsorge* · *Wohnen* · *Finanzen*
  (Zahlungen, Vermögen, Ausweise/Befreiungen, Abrechnungen) · *Beteiligte* · *Vorgänge & Aufgaben* ·
  *Dokumente*. Dafür verteilt die Reiterleiste auch die **Feldbereiche** einzeln (nicht mehr alle Felder in
  „Allgemein“); „Bearbeiten“ zeigt alle Feldbereiche, nach Speichern/Abbrechen gilt wieder der Reiter.
- **Biografie** (Textfeld) bleibt als Freitext; die Matrix B2 ergänzt sie. Diagnosen/Hilfsmittel bleiben Felder.
- **Kontakt-Feld „Rolle“** bleibt die allgemeine Rolle; neu ist die Rolle *in dieser Akte* (Punkt 6b) – Hausarzt bei
  Person A, Facharzt bei Person B. Bestehende Verknüpfungen bekommen keine Rolle (bleibt leer).
- **Berichte**: Anfangsbericht 5.1–5.3 füllen sich aus Sicht der Person und Zielen; Abschnitte 1–3 und 4.2 bekommen
  die Merkmale der Bereiche als Stichpunkte. Vorlagen-MD5 in `$frueher` nachtragen.
- **Zahlungen**: neue Kategorie leer bei Bestand; Monatstabellen gruppieren erst, wenn vergeben.
- **Panels anordnen**: neue Panels erscheinen dort; Feldbereiche bleiben je Reiter fest (Metadaten).
- **Datenschutz**: neue Felder sind Gesundheits- und Identitätsdaten (Art. 9 DSGVO) – Sichtbarkeit über Team-Rechte
  der Person wie bisher; Steuer-ID/Versicherungsnummern ins Änderungsprotokoll (14c). Online-Konten: Hinweis „keine
  Passwörter“ im Feld.

**Schritte** (jeweils eigene Version, Test, Browserprüfung mit Beispielperson):

2b.1 **Reiter für Feldbereiche + Felder der Person** (M): Reiterleiste verteilt Feldbereiche; neue Felder aus A1, A3,
     A5, B1, B1a, B4 (Notfall), B5, B8 (Schuldnerberatung), B11; generische Platzhalter `{{betreuter.<feld>}}`.
     *Prüfkriterium:* jede Formularzeile aus A1/A3/A5/B1/B1a/B11 hat ein Feld im passenden Reiter; ein Feld erscheint
     ohne Codeänderung als Platzhalter in einer Vorlage. **Erledigt in 1.11.0** (Notfallübersicht kommt mit 2b.3, weil
     sie Hausarzt, Krankenkasse und Notfallkontakte aus den Rollen braucht).
2b.2 **Stammblatt-Merkmale** (M): Objekt mit Katalog (B2–B5, B10, B11), Panel je Bereich mit allen Katalog-Zeilen
     (fehlende als „offen“), Quelle P/D/Dr/B und Status ✓/?/–; Platzhalter je Bereich. *Prüfkriterium:* Stammblatt-Vorlage
     zeigt alle Bereiche mit den erfassten Zeilen. **Erledigt in 1.12.0** (Panels in den Reitern, Vorlage „Stammblatt“
     mit Teil B1, B1a, B2–B5, B10, B11; DocxMerge kennt Listennamen mit Punkt).
2b.3 **Rollen in der Akte** (= 6b, M): Rolle, Aktenzeichen, Notfallkontakt, informiert am, Rückmeldung am an der
     Verknüpfung Person↔Institution/Kontakt; Panel „Beteiligte“. *Prüfkriterium:* derselbe Arzt hat bei zwei Personen
     unterschiedliche Rollen; Vorlage **Notfallübersicht** nennt Hausarzt und Krankenkasse mit Versichertennummer.
     **Erledigt in 1.13.0**, dazu auf Wunsch des Nutzers: Stammblatt-Zeilen zeigen die Beteiligten ihrer Rollen mit
     Zusatz als Qualifier („Rolle (Zusatz): Name“) und verknüpfen neue direkt aus der Zeile; Panel „Beteiligte“ ersetzt
     die Panels Institutionen/Kontaktpersonen an der Person.
2b.3a **Verlauf und Quellen** (M; Wunsch des Nutzers, [ADR 0011](../adr/0011-verlauf-und-aufgabenvorlagen.md)):
     Stammblatt-Merkmale und Rollen in der Akte mit *gültig ab/bis*; „Neuer Stand“ beendet den bisherigen am Vortag,
     Bearbeiten bleibt für Korrekturen; Panel zeigt den aktuellen Stand und auf Wunsch den Verlauf; Vorlagen zeigen den
     Stand zum Stichtag. Dokumente als Quelle an Merkmalen und Beteiligten. Wichtige Einzelfelder (Pflegegrad, GdB,
     Merkzeichen, Wohnform, Familienstand, Betreuungsart, Aufgabenkreise, Einwilligungsvorbehalt, Vorsorge …) ins
     Änderungsprotokoll. *Prüfkriterium:* Pflegegrad-Zeile mit Stand „2“ bis 28.02. und „3“ ab 01.03. – Stammblatt zum
     15.02. zeigt 2, zum 15.03. zeigt 3; Hausarztwechsel: alter Arzt erscheint nur noch im Verlauf.
     **Erledigt in 1.14.0** (dabei behoben: Vorgänger ging beim Anlegen über die Oberfläche verloren – betraf auch
     „Folgezahlung“ seit 1.9.7; jetzt `readOnlyAfterCreate`).
2b.3b **Aufgabenvorlagen** (M–L; korrigiert in 1.16.0, siehe ADR 0001/0011): bearbeitbares Objekt *Aufgabenvorlage*
     mit Thema (Vorgangsart, Vorschlag für den Vorgangsnamen), zuständiger Rolle, Aufgaben („Name | Aufgabenart | Tage“),
     Beschreibung mit Platzhaltern aus Stammdaten und Erstgespräch (in der ersten Aufgabe), Stammblatt-Zeile; 19 mitgeliefert.
     „Aufgaben aus Vorlage“ (Menü ▾ an der Person bzw. „+ Aufgaben“ in der Stammblatt-Zeile) legt **Aufgaben** in einem
     bestehenden Vorgang an (vorgeschlagen: offener Vorgang zum Thema; neuer Themen-Vorgang nur auf Wunsch). Die
     **Aufgabe** trägt Beteiligte (Institutionen, Kontakte – dort unter „Aufgaben“ sichtbar), Dokumente (Brief aus der
     Aufgabe, ONLYOFFICE), Stammblatt-Zeile und Ergebnis; Panel „Akte“ schreibt den Stand fort. **Fristaufgaben** aus
     „bis“-Daten (Stammblatt-Stand, Rolle in der Akte) per Klick. Rückfluss beim Erledigen mit Ergebnis.
     *Prüfkriterium:* Vorlage „Pflegegrad“ legt drei Aufgaben im Vorgang „Krankenversicherung“ an, kein neuer Vorgang;
     Erledigen mit „Pflegegrad 3 ab 01.03.“ wird neuer Stand in B4. **Erledigt in 1.16.0** (1.15.0 legte fälschlich
     Vorgänge an).
2b.3c **Standardvorgänge** (M; [ADR 0012](../adr/0012-standardvorgaenge.md)): Katalog von 27 Themen-Vorgängen nach
     Aufgabenkreisen (Krankenversicherung, Pflegekasse, Medizinische Versorgung, Schwerbehinderung, Eingliederungshilfe,
     Krisen, Bank und Konten, Schulden, Rente, Steuern, Haftpflicht, Hausrat, Bestattungsvorsorge, Mietwohnung,
     Einrichtung, Energie und Rundfunk, Schlüssel/Hausnotruf, Bürgergeld, Grundsicherung, Wohngeld, Behörden und
     Ausweise, Unterbringung, Gerichts-/Strafverfahren, Post/Telefon/digitale Konten, Vorsorge, Arbeit und
     Tagesstruktur, Familie und soziales Umfeld); „Vorgänge aus Stammdaten“ mit Begründung; Stammblatt-Zeile zeigt ihren
     Vorgang und legt ihn an; Aufgaben aus Vorlage auch im Vorgang. *Prüfkriterium:* jede Stammblatt-Zeile (außer
     Biografie) hat einen Standardvorgang; eine Krankenkasse als Beteiligte schlägt „Krankenversicherung“ vor.
     **Erledigt in 1.17.0** (bestehende Vorgänge zugeordnet; Aktionen der Stammblatt-Zeile im Menü „⋯“).
2b.3d **Themenkarten** (M, ADR 0013): Gesundheit & Vorsorge als Karten je Stammblatt-Zeile – Felder der Person direkt
     bearbeitbar, Listen von Angaben (Diagnosen mit ICD-10-GM-Suche, Medikamente, Allergien, Hilfsmittel), Einschätzung;
     Aufbewahrungsorte als ergänzbare Auswahl; alte Freitextfelder übernommen. **Erledigt in 1.19.0**; in 1.19.1 jede Karte
     mit Auswahlfeldern (Versicherung, Pflegeleistungen, EGH, Krisenplan, Einwilligungsfähigkeit, Bestattung, Postweg …). Nächster Schritt:
     Wohnen, Person & Wünsche und Beteiligte/Behörden im selben Aufbau – **erledigt in 1.20.0**. 1.20.1: Reiter
     „Rechtliches“ statt „Beteiligte“; Rollen in der Akte in den Listen unter Allgemein (Spalte Rolle, Zeilenmenü).
2b.4 **Erledigt in 1.24.0**: Zahlung mit Position, Zahlweg, Fälligkeit, Konto, Vertragsnummer, Kündigungsfrist,
     Bewertung; Vermögen mit Zugriff, P-Konto, Sperrvereinbarung, Schulden mit Titel/Pfändung, Rate, nächstem Schritt;
     B7c-Prüfpunkte als Erstfristen; Stammblatt B7–B9 aus der Akte. Ursprünglich:
     **Zahlungen, Vermögen, Schulden erweitern** (S–M): Kategorie, Zahlweg, Fälligkeit, Vertragsnummer, Kündigungsfrist,
     Bewertung; Zugriff/Vollmachten, P-Konto; Titel/Pfändung, Rate, nächster Schritt. *Prüfkriterium:* B7a, B8, B9
     vollständig aus den Daten.
2b.5 **Ausweise und Befreiungen** (S–M): Objekt mit Ablauf-Aufgabe. *Prüfkriterium:* Rundfunkbefreiung bis 31.03. →
     Aufgabe am 03.02. **Erledigt in 1.21.0** – statt eigenem Objekt über die „bis“-Felder der Themenkarten (Rundfunk,
     Ausweis, Schwerbehindertenausweis, Gesamtplan, Zuzahlungsbefreiung, Bewährung; `betreuungAblauffristen.json`).
2b.6 **Ziele** (M): Objekt, Panel, Platzhalter, Bericht 5.1–5.3 vorbefüllt. *Prüfkriterium:* Ziel erscheint im
     Anfangs- und Jahresbericht. **Erledigt in 1.22.0** (ADR 0014): Ziele in den Karten und im Panel „Ziele“, Aufgaben
     mit Ziel und Unterstützungsform, Berichte 5.1–5.3 (Anfang, Jahr, Schluss) aus der Akte.
2b.7 **Erledigt in 1.23.0**: Dialog Erstgespräch (A1–A5), Termin mit Kontaktart Erstgespräch, Akut-Aufgaben,
     Vorlage „Erstgespräch“ (Teil A und C), Vermögenssicherung als Erstfristen. Ursprünglich:
     **Erstgespräch und Erstmaßnahmen** (M): Kontaktart Erstgespräch, Akutcheck mit Aufgaben, Vermögenssicherung als
     Erstfristen, Vorlagen **Erstgespräch** und **Stammblatt** (vorbefüllt, mit A2-Checkliste). *Prüfkriterium:* das
     Formular des Nutzers lässt sich vollständig aus der Akte erzeugen.

### Phase 2c – Abgleich mit BdB at work (Dezember 2026)

Quelle: Online-Dokumentation von BdB at work (atwork-dokumentation.notion.site; Falldaten, Büroverwaltung, Dokumente,
Kontakte, mobile, Sonstiges). Vorhanden ist hier bereits: Fallakte mit Reitern, Wiedervorlagen als Aufgaben (an Person,
Vorgang, Stammblatt-Zeile, Beteiligten), Kontakte unabhängig von der Akte mit Rollen je Akte, Vermögensverzeichnis,
Vergütung, Posteingang mit OCR und Volltextsuche (paperless), Textverarbeitung (ONLYOFFICE), Bestandslisten.
Sinnvolle Ergänzungen (nur Open Source bzw. Eigenbau):

| Nr. | Ergänzung | Vorbild in BdB at work | Umfang |
|---|---|---|---|
| 2c.1 | **Stammdaten im Vorgang**: Panel „Stammdaten“ zeigt die Stammblatt-Zeilen, Felder und Beteiligten seines Standardvorgangs, Stand fortschreiben direkt dort – **erledigt in 1.18.0** | Falldaten-Übersichtsseiten je Bereich | S–M |
| 2c.2 | **Merkmal-Formular** mit Beteiligten (Institutionen, Kontakte) und „Aufgaben aus Vorlage“ – **erledigt in 1.18.0** | Kontaktblöcke in den Falldaten, gebundene Wiedervorlagen | S–M |
| 2c.3 | **Platzhalter sichtbar**: Platzhalter-Übersicht im Briefdialog und auf der Vorlagen-Seite (durchsuchbar, Werte der Person, Kopieren) – **erledigt in 1.25.0**; Feld-Tooltips bewusst nicht (Übersicht deckt es ab) | Schnellhilfe mit Platzhalter je Feld, Gesamtliste der Textplatzhalter | S |
| 2c.4 | **Bedingte Textausgabe** in Vorlagen: `{{#wenn betreuter.sterbedatum}}…{{/wenn}}`, `{{#wennnicht …}}`, `{{sonst}}`, Vergleiche – **erledigt in 1.25.0** | IFSET/IFNOTSET, Vergleichsoperatoren | M |
| 2c.5 | **Rückfragen vor dem Brief** (dialoggesteuerte Vorlagen): Vorlage definiert Fragen (Text, Datum, Auswahl, Ja/Nein), Antworten als Platzhalter, je Person gemerkt – **erledigt in 1.27.0** (auch automatisch aus `{{frage.…}}` der Vorlage) | Dialoggesteuerte Dokumente (.DLG) | M |
| 2c.6 | **Rollen nach Institutionsart**: beim Verknüpfen aus einer Zeile zuerst Institutionen der passenden Art (Krankenkasse, Jobcenter …); Löschen von Institutionen/Kontakten mit Rollen in Akten verhindern bzw. warnen – **erledigt in 1.26.0** (Löschsperre, Zusammenführen überträgt Rollen vollständig) | Kontaktkategorien je Kontaktblock, Löschsperre | S–M |
| 2c.7 | **Absenderprofile/Briefköpfe**: mehrere Profile (Büro, je Betreuer:in, Verein) wählbar im Briefdialog – **erledigt in 1.28.0** (mit Logo und Briefkopf als Word-Datei je Profil) | Briefköpfe & Firmenprofile | M |
| 2c.8 | **Formularsammlung**: ausfüllbare PDF-Formulare (Anträge, Länderformulare) mit Feldzuordnung zu Platzhaltern, vorbefüllt erzeugen – **erledigt in 1.29.0** (qpdf, ADR 0015; Weiterausfüllen in ONLYOFFICE) | Formularcenter, ausfüllbare PDF-Formulare | M–L |
| 2c.9 | **Akte drucken / ausgliedern**: Falldaten-Auszug als PDF (wählbare Bereiche) und Übergabe-/Archivpaket (ZIP: Daten als JSON + Dokumente), Wiedereinspielen; Grundlage für Abgabe und Löschkonzept (14b) – **erledigt in 1.30.0** (Auszug und Paket), Wiedereinspielen **in 1.36.0** (immer als neue Akte, Abgleich der Beteiligten) | Druckdialog der Falldaten, Ausgliedern von Falldaten | M–L |
| 2c.10 | **Erledigt in 1.31.0** (§§ 23–25 BtOG geprüft): **Registrierung nach BtOG** für Betreuer:innen: Nachweise (Sachkunde, Berufshaftpflicht, Führungszeugnis, Schuldnerauskunft) mit Ablaufdaten als Aufgaben; Mitteilungen an die Stammbehörde | Betreuerregistrierung nach BtOG | S–M (Pflichten vorher im BtOG prüfen) |
| 2c.11 | **Export für die Buchhaltung**: Vergütungen und Zahlungseingänge als CSV (DATEV-ähnlich) – **erledigt in 1.32.0** (Übersicht und Buchungsliste, Konten aus der Config) | Export nach Excel/CSV/FIBU | S |
| 2c.12 | **Mobile Hausbesuch-Ansicht**: Person suchen, Kontakt erfassen, Foto/Dokument hochladen, Anruf/E-Mail antippen (EspoCRM-Weboberfläche, eigene schlanke Seite) – **erledigt in 1.33.0** (Menüpunkt „Unterwegs“) | BdB at work mobile | M |
| 2c.13 | **Kalender/Kontakte nach außen**: ICS-Abo (13b) und CardDAV/vCard-Export der Beteiligten | Outlook Interchange | S–M – **erledigt in 1.34.0** (ICS-Abo mit Anzeige je Benutzer:in, vCard der Beteiligten; CardDAV nicht) |
| 2c.14 | **Haushaltsbuch/Buchhaltung** je Person mit Kontenimport (CSV/CAMT) – bereits Punkte 11/11a | Kontenverwaltung, Buchhaltung, Haushaltsbuch | M–L – **erledigt in 1.35.0** (ADR 0016) |
| 2c.15 | **eBO** (elektronisches Bürger- und Organisationenpostfach) – nur prüfen: freie Anbindung möglich? sonst außerhalb (siehe 14) | eBO.connect | prüfen – **erledigt** (ADR 0017: kein eBO-Client im CRM; zugelassenes eBO-Programm oder Mein Justizpostfach, Dokumente aus dem CRM) |

Nicht übernommen: eigene Menüstrukturen je Fall (bei uns „Panels anordnen“ und Reiter), Windows-spezifisches
(Terminalserver, Installation per Active Directory).

### Phase 3 – rechtliche Lücken schließen

7. **Genehmigungen und Unterbringung** (M): Objekt „Genehmigung“ (Begriff im Glossar; Aufgabenart
   „Genehmigung Betreuungsgericht“ wird per Migration zu „Genehmigung beantragen“, auch an bestehenden Aufgaben) an Person/Vorgang – Art (Unterbringung § 1831,
   freiheitsentziehende Maßnahme, Wohnungsaufgabe § 1833, Grundstück/Erbschaft §§ 1848 ff., ärztliche Maßnahme),
   beantragt/erteilt am, **gültig bis** (einstweilig max. 6 Wochen, endgültig in der Regel 1, höchstens 2 Jahre),
   Aktenzeichen; Aufgabe „Verlängerung prüfen“ vor Ablauf; Hinweis auf Mitteilung bei vorzeitiger Beendigung (§ 1831 Abs. 3).
   Dazu Fristen für die Überprüfung des Einwilligungsvorbehalts und für die vorläufige Bestellung (Betreuungsart aus 6a).
   *Prüfkriterium:* Keine Genehmigung läuft ab, ohne dass vorher eine Aufgabe fällig war.
   **Erledigt in 1.9.5:** Objekt Genehmigung (Panel an Person und Vorgang), Aufgabe „Verlängerung prüfen“, Aufgabenart
   „Genehmigung beantragen“ (umbenannt), Stichtage für Einwilligungsvorbehalt und vorläufige Bestellung. Nebenbei behoben:
   mehrere neue Werte in eigenen Auswahllisten überschrieben sich bei der Installation.
8. **Betreuungsende** (M, zusammen mit 9): Status „Beendet“ wird per Migration zu „Aufgehoben“ (Glossar: Aufhebung, Abgabe, Tod);
   Statuswechsel mit Datum startet je Weg passende Aufgaben Schlussbericht, Schlussrechnung,
   Herausgabe (§ 1872), letzte Vergütung, Mitteilungen (Bank, Sozialleistungsträger, Vermieter); offene Fristen anderer
   Art werden gemeldet statt still gelöscht; Aufbewahrungsfrist der Akte als Datum.
   *Prüfkriterium:* Beenden einer Testperson erzeugt die vollständige Abschlussliste.
   **Erledigt in 1.9.6.** Aufbewahrungsfrist mit dem Löschkonzept in 1.37.0 (14b).
9. **Mitwirkungspflichten: Bestandslisten** (M, zusammen mit 8 – braucht das Ende-Datum je Betreuung):
   - **Stichtagsliste:** alle an einem Stichtag geführten Betreuungen (auch inzwischen beendete) mit Aktenzeichen,
     Amtsgericht und Beginn.
   - **Zeitraumliste:** alle im Zeitraum von–bis geführten Betreuungen mit Beginn und ggf. Ende.
   - Ausgabe als PDF und CSV; halbjährliche Aufgabe „Meldung an die Stammbehörde“ (BtOG).
   Grundlage: Beginn/Ende am Vorgang „Rechtliche Betreuung“ (bzw. Bestellt am / Betreuungsende).
   *Prüfkriterium:* Stichtagsliste zum 30.06. enthält eine am 15.07. beendete Betreuung, aber keine ab 01.07. begonnene.
   **Erledigt in 1.9.6** (Knopf „Bestandsliste“ in der Personenliste; Meldung als halbjährliche Büro-Aufgabe).

9a. **Vergütung: Zahlung nachhalten** (S): nach „Festgesetzt“ Aufgabe „Zahlungseingang prüfen“ (z. B. +6 Wochen),
    Status „Bezahlt“ erledigt sie. **Erledigt in 1.9.1.**

### Phase 4 – Vermögenssorge

9b. **Regelmäßige Zahlungen** (M–L, Begriffe im Glossar): Panel „Zahlungen“ an der Person – Bezeichnung,
    Einnahme/Ausgabe, von wem bzw. an wen (Adressbuch), Betrag, Turnus, Beginn, Ende, Bescheid (Dokument).
    **Folgezahlung** per Knopf: übernimmt alles, alte Zahlung endet am Vortag – der Verlauf bleibt.
    Monatsübersicht an der Person zum Stichtag (Einnahmen, Ausgaben, Überschuss/Fehlbetrag; Turnus auf den Monat
    umgerechnet). Aufgabe „Weiterbewilligung beantragen“ vor dem Ende befristeter Leistungen.
    **In Dokumenten:** Monatstabelle der Berichte füllt sich; neue Briefvorlage „Übersicht laufende Zahlungen“ (zum
    Stichtag, je eine Tabelle Einnahmen/Ausgaben mit Summen). Dafür lernt `DocxMerge` **Tabellenzeilen wiederholen**
    (eine Vorlagenzeile je Eintrag) – nutzbar auch für andere Listen.
    Kontenstände bleiben getrennt (Punkt 10, Momentaufnahmen fürs Vermögensverzeichnis); beides erscheint im Bericht.
    *Prüfkriterium:* Zahlungsübersicht zum Stichtag stimmt mit den laufenden Zahlungen überein; eine Rentenerhöhung als
    Folgezahlung ändert die Monatssumme ab dem neuen Beginn.
    **Erledigt in 1.9.7.**

**Banking extern:** Kontoumsätze und Überweisungen (FinTS/HBCI, SEPA, TAN) mit **Hibiscus** (Jameica, Open Source)
statt Eigenbau; Kategorien/Kontierung dort, Übergabe als CSV/CAMT. Vorher prüfen: Kategorie-Regeln und Exportformat.

10. **Konten und Vermögenswerte** (M): je Person Konten, Depots, Versicherungen, Forderungen/Schulden mit Stand und
    Stichtag; daraus Vermögensverzeichnis (§ 1835) als Brief.
    **Erledigt in 1.10.0:** Vermögensposten mit Ständen (Nachweis als Dokument), Panel „Vermögen“ zum Stichtag mit
    Reinvermögen, Briefvorlage „Vermögensverzeichnis“ (mit regelmäßigen Zahlungen und Versicherung), Vermögensentwicklung
    im Jahres- und Schlussbericht, Stichtag im Briefdialog. Kontoumsätze bleiben extern (Hibiscus, Punkt 11).
11. **Rechnungslegung vorbereiten** (M, ggf. L): zuerst eine ONLYOFFICE-Tabellenvorlage (Einnahmen/Ausgaben nach
    Kategorien, Anfangs-/Endbestand per Formel, Kontoauszug als CSV einfügen) – erst wenn das nicht reicht: Import (CSV/CAMT), Zuordnung Einnahmen/Ausgaben nach Kategorien,
    Anfangs-/Endbestand, Ausgabe als Anlage zur Rechnungslegung (§ 1865). Vorher klären: welches Format das Gericht
    erwartet und ob die Bank CAMT liefert.
    *Prüfkriterium:* Rechnungslegung eines Testjahrs ergibt Endbestand = Kontostand.
    **Erledigt in 1.35.0** (Plan 2c.14, ADR 0016): Kontobewegungen mit Import (CAMT.053, CSV), Kategorien, Haushaltsbuch,
    Briefvorlage „Rechnungslegung“ mit Abgleich; statt Hibiscus.
11a. **Kassenbuch** (M): Barkasse/Taschengeld je Person mit Buchungen, Bestand und Quittung als PDF; fließt in die
    Rechnungslegung. Nur wenn Barkassen geführt werden (bei Heimbewohnern oft das Heim).
    **Erledigt in 1.35.0:** Vermögensposten „Bargeld“ mit Kassenbuchungen, Beleg und Quittung als PDF.

### Phase 5 – Kommunikation

12. **E-Mail in der Akte** (M; fasst die bisherigen Punkte 12 und 13a zusammen):
    - **Abruf:** Postfächer in EspoCRM (Büro, Mitarbeitende); Zuordnung eingehender Mails über die Absenderadresse zu
      Person bzw. Institution/Kontakt, Vorgang vorgeschlagen wie im Posteingang.
    - **Versand** aus der Akte mit Dokumenten als Anhang.
    - **Archivierung:** ein- und ausgehende Mails samt Anhängen als Dokument (EML bzw. PDF) in paperless, mit Person,
      Absender, Empfänger, Vorgang; dafür Tika/Gotenberg (13d).
    - Gescannte Anhänge alternativ über eine paperless-Mailregel in den Posteingang.
    *Prüfkriterium:* Eine Mail vom Jobcenter landet mit Anhang als Dokument bei der richtigen Person und im Vorgang.
    **Erledigt in 1.41.0:**
    - Zuordnung eingehender Mails: Aktenzeichen bzw. Aktennummer im Betreff, eigene Adresse der Person, Beteiligte:r
      genau einer Akte. Sonst „E-Mails zuordnen“ in der E-Mail-Liste mit Vorschlägen bzw. „Akte zuordnen“ an der Mail.
    - Ablage: Ein Job legt ein- und ausgehende Mails der Akte als EML in paperless ab. Anhänge eingehender Mails kommen
      in den Posteingang, dort erkennt die Fristerkennung Bescheide.
    - Versand: „E-Mail schreiben“ an der Person (Empfänger aus den Beteiligten, Betreff mit Aktenzeichen), „Per E-Mail
      senden“ am Dokument (Office-Dateien wahlweise als PDF), „Als E-Mail senden“ im Briefdialog.
13. **Termine und Hausbesuche** (S, Bordmittel): EspoCRM-Kalender und Termine mit Ort, mobil im Browser; nur Tagesliste
    prüfen. Fällt mit Punkt 4 zusammen.
13b. **Kalender-Abo** (S–M): ICS-Link je Benutzer (nur lesen) für Handy/Outlook; Zwei-Wege-Abgleich bleibt außerhalb.
    **1.48.1:** Knopf „Kalender-Abo“ oben auf der Kalenderseite neben der Ansichtswahl statt in den Listen Termine und
    Aufgaben (Hinweis des Nutzers); Startskript `lib/kalender-abo.js`, nicht im Dashboard-Kalender.
13c. **Serienbrief** (M): eine Vorlage an viele Empfänger bzw. für viele Personen (z. B. Rundschreiben, Jahresanfragen).
    **Erledigt in 1.42.0:**
    - Knopf „Serienbrief“ in der Personenliste. Empfänger sind die betreuten Personen selbst oder die aktiven
      Beteiligten einer Rolle je Akte.
    - Vorschau der Paare mit Prüfung der Anschrift. Je Brief entsteht ein Dokument in der Akte, dazu ein Sammel-PDF
      (ONLYOFFICE und qpdf).
    - Empfänger mit E-Mail-Adresse wahlweise per E-Mail: Entwürfe, die nach Durchsicht gesendet werden.
    - Der Text kommt über `{{brief.text}}`, neu im Standardbrief; unveränderte Standardbriefe werden bei der Installation
      erneuert.
13d. **Office-Formate im Archiv** (S, Einstellen): paperless mit **Tika** und **Gotenberg** (Docker) für DOCX/XLSX/E-Mail –
    Voraussetzung für Punkt 12. **Erledigt im Dezember 2026** (nur Dienste, kein neues Paket): Tika 3.3.1.0 und Gotenberg 8.38 (wie in der Beispielkonfiguration
    von paperless 3.5.1), E-Mails ohne externe Inhalte. Mit einem DOCX und einer EML geprüft: Text erkannt, Archiv-PDF
    erzeugt. „In paperless ablegen“ wandelt Office-Dateien weiterhin über ONLYOFFICE in PDF um.
14. **Elektronischer Rechtsverkehr** (prüfen): ob und wie Schreiben an Gerichte elektronisch eingereicht werden (beBPo)
    und ob eine Übergabe aus der Akte sinnvoll ist – erst Bedarf klären, nicht bauen.
    **Geprüft im Dezember 2026** (ADR 0017): Versand über eBO-Programm oder MJP außerhalb; Ablageordner des
    eBO-Programms als paperless-Eingang erst, wenn ein Programm im Einsatz ist.

### Phase 5b – Auswertung und Datenschutz

14a. **Auswertungen** (M oder extern): Fallbelastung je Mitarbeitende:r, Fristeneinhaltung, Vergütungen, mittellos/
    nicht mittellos – als Dashlets oder mit **Metabase** (Open Source, nur Lesezugriff auf die Datenbank).
    **Erledigt in 1.40.0** als Seite „Auswertungen“ im CRM, ohne Metabase. Sie zeigt für einen Zeitraum Fallbelastung,
    Fristeneinhaltung, Vergütungen und persönliche Kontakte, jeweils mit CSV-Export. Admins und Büro sehen alle
    Mitarbeiter:innen, Betreuer:innen nur sich selbst.
14b. **Löschkonzept** (M): Aufbewahrungsende je Akte, Job mit Freigabe, der abgelaufene Akten samt paperless-Dokumenten
    löscht; Fristen rechtlich klären. **Erledigt in 1.37.0** (ADR 0018): „Aufbewahrung bis“ (10 Jahre, 30 bei Freiheit/
    Gesundheit, nicht vor der Steuerfrist), Aufgabe zur Freigabe, Löschen nur durch Admins, Löschprotokoll ohne Namen.
14c. **Änderungsprotokoll** (S, Einstellen): weitere Felder auf „protokolliert“ (Gesundheitsdaten, Vermögen, Rollen).
    **Erledigt in 1.38.0:** Felder zu Identität, Anschrift, Verfahren, Vorsorge, Gesundheit, Vermögen, Genehmigungen und
    Zahlungen protokolliert, die freien Texte der persönlichen Sicht bewusst nicht (Datensparsamkeit). Im Verlauf der
    Person stehen Anlegen und Löschen von Einträgen, Rollen in der Akte (alt → neu) und eingelesene Kontoauszüge. Das
    Audit-Protokoll ist für die Rolle Betreuer/in freigegeben.
14d. **Vertretung** (S): befristete Teamzugehörigkeit für Urlaub/Krankheit. **Erledigt in 1.39.0:** Menüpunkt
    „Vertretungen“ (vertretene Person, Vertretung, von–bis, Anlass). Die Vertreter:in ist in diesem Zeitraum Mitglied
    in den Teams der vertretenen Person und hat die Rechte ihrer eigenen Rolle. Danach werden nur die so hinzugefügten
    Teams wieder entzogen. Dazu kommen eine Benachrichtigung, ein Panel und ein Dashlet mit den offenen Aufgaben bis zum
    Ende. Anlegen dürfen die vertretene Person selbst und Admins.

### Phase 6 – Technik (begleitend, jeweils vor dem Umbau eines Bereichs)

15. **Berichtsfristen in PHP + Testgerüst** (M) – **vor Phase 2/3**, weil Kontaktwarnung, Genehmigungen, Betreuungsende
    und Stammbehörde neue Fristen anlegen. Detailplan: [`2026-12-02-berichtsfristen-in-php.md`](2026-12-02-berichtsfristen-in-php.md).
    **Erledigt in 1.9.0** (ADR 0009).
16. **Posteingang aufteilen** (M): `Posteingang\Service` nach Zweck schneiden (siehe 3.2), `posteingang.js` in Teilansichten.
    **Server erledigt in 1.44.0:** `Posteingang\Service` (966 Zeilen) aufgeteilt in `Posteingang\Eingang` (Liste,
    Dokument, Zuordnen, Vorgangsvorschlag), `Auswahl` (Absender, Dokumenttypen, neue Einträge), `Schriftstuecke` (Person,
    Vorgang, Vorschau-Prüfung), `Zugriff` (Rechte, Tag → Person) sowie `Paperless\Kennzeichen` (Ablage-Tag, Vorgangsfeld,
    Posteingangs-Tags – auch von „In paperless ablegen“ genutzt, dort die Kopie entfernt) und `Paperless\Abgleich`.
    Geprüft mit aufgezeichneten Antworten aller lesenden Endpunkte vor und nach dem Umbau (identisch) und einem
    Testschreiben durch Zuordnen, Optionen, Abgleich und Ablage.
    **Oberfläche in 1.44.1:** `posteingang.js` (961 Zeilen) in Seite (Liste, Blättern, Admin-Aktionen, 279 Zeilen),
    `posteingang/formular.js` (Formular für ein Dokument, Methoden wortgleich, per Mixin eingebunden) und
    `posteingang/hilfen.js` geteilt; im Browser mit einem Testschreiben bis zum Zuordnen geprüft.
17. **Kompatibilität EspoCRM 10** (S): installiert ist 10.1.4, das README nennt „getestet mit 9.3.11“ – Abgleich und
    README nachziehen. **Erledigt 2026-12-02:** Fehlerprotokoll der 10.1.4 frei von Meldungen der Erweiterung, README angepasst.
18. **Migrationen ordnen** (S–M): `AfterInstall.php` in benannte, wiederholbare Migrationsklassen. **Erledigt in 1.43.0:**
    15 Schritte in `Modules/Betreuung/Migration/` (Interface `Schritt`), `AfterInstall.php` reiht sie nur noch ein
    (1014 → 45 Zeilen). Geprüft mit einem Fingerabdruck des Installationsergebnisses vor und nach dem Umbau und bei
    wiederholter Installation – identisch.
19. **Weitere Tests über das Testgerüst** (M): Gericht-Abgleich, Aufgaben-Zuordnung, Anschrift, Vergütungsentwürfe.
    **Erledigt in 1.45.0:** `tests/zuordnungen-test.php` (17 Prüfungen) für Anschrift, Gericht-Abgleich Person ↔
    Vorgang, Berichtsaufgaben am Vorgang „Rechtliche Betreuung“, Person an Aufgaben und Vergütungsentwürfe. Dabei
    gefunden und behoben: Ein Entwurf ohne gültigen Vorgang brach die Neuberechnung aller übrigen Entwürfe ab; er wird
    jetzt übersprungen und im Protokoll genannt.
20. **Wissensgraph** (S): nach jeder Phase `/graphify . --update`. Zuletzt am 10.12.2026 (nach 1.42.0): 2924 Knoten, 242 Gruppen.

### Phase 7 – Rückmeldungen aus der Nutzung (10.12.2026)

Wünsche des Nutzers, geprüft gegen Code und Instanz (1.45.0); ergänzt am selben Tag um 33–36.

Reihenfolge:
1. schnelle Verbesserungen der Oberfläche (21–24);
2. Menü „Organisation“ (33);
3. Kontaktmodell (25), darauf Gespräche (26) und Übergabe (29);
4. Scan, IBAN, Eingangswege (27, 28, 30, 34, 35);
5. Design (36) – als Thema ohne Eingriff in die Masken, darum jederzeit einschiebbar; die Grundlagen (Farben, Schrift,
   Abstände) am besten vor größeren neuen Masken;
6. gemeinsame Anmeldung (31, eigene Infrastruktur).

21. **Datumsformat 31.12.2026 überall** (S).
    *Ist:* EspoCRM steht auf `DD.MM.YYYY`. Die eigenen Masken nutzen aber 27 native Felder `<input type="date">` in 13
    Dateien (Serienbrief- und Brief-Modal, Beteiligung, Buchungen, Erstgespräch, Auswertung, Haushaltsbuch, Unterwegs u. a.).
    Diese zeigen das Format der Browsersprache, bei englischem Browser also `12/31/2026`.
    *Plan:* ein gemeinsames Datumsfeld (Eingabe `TT.MM.JJJJ`, Kalender wie in EspoCRM, intern ISO) und alle 27 Stellen
    darauf umstellen; Texte aus PHP (Verlauf, Briefe, Protokolle) auf `d.m.Y` prüfen.
    *Prüfkriterium:* Ein Browser auf Englisch zeigt in keiner Maske ein anderes Format als `31.12.2026`; ein Test
    sucht im Client nach `type="date"`.
    **Erledigt in 1.46.0:**
    - `betreuung:datum-eingabe` stellt jedes native Datumsfeld einer Ansicht auf ein Textfeld `TT.MM.JJJJ` mit dem
      Kalender von EspoCRM um, auch später eingefügte Felder. `value` und `val()` bleiben ISO, darum blieb der Code
      der 13 Masken unverändert; getippt werden darf auch `1.2.26`.
    - Im Browser mit englischer Sprache geprüft: „Akte drucken“, Auswertung, Erstgespräch (14 Felder), Auswahl im
      Kalender, change-Ereignis.
    - Server-Texte formatieren schon deutsch (keine Fundstellen).
    - `tests/js/datum-test.cjs` wacht über neue Masken; `tools/browser.mjs` kennt `BROWSER_LANG`.
    **Nachtrag 1.46.1** (Hinweis des Nutzers: „10 Sep, 2025“ bei Aufgaben): Das war das „lesbare Datum“ von EspoCRM in
    Listen und Detailansichten. Die Installation schaltet es ab (`readableDateFormatDisabled`, dazu `DD.MM.YYYY` und
    `HH:mm`, solange noch die EspoCRM-Vorgabe gilt). Die Kurzzeit im Verlauf und in Benachrichtigungen
    (`datetime-short`) richtet sich nicht danach; ein Startskript (`lib/datum-kurz.js`) zeigt dort ebenfalls
    `07.12.2026`, heute nur die Uhrzeit. Geprüft: Aufgabenliste, Aufgabe, Vorgang, Person mit Verlauf,
    Benachrichtigungen, Kalender; `tests/einstellungen-test.php`.
22. **Beteiligte mit Symbol** (S).
    *Ist:* In den Stammdaten (`betreuter/panels/merkmale.js`) stehen verknüpfte Beteiligte als reiner Link; Vorgänge und
    Aufgaben haben schon ein Symbol.
    *Plan:* Institution mit Gebäude-, Kontaktperson mit Personensymbol (wie in „Beteiligte/r hinzufügen“), als kleine
    gemeinsame Hilfe, die auch die übrigen Beteiligten-Listen nutzen.
    *Prüfkriterium:* im Browser an Erika Beispiel geprüft.
    **Erledigt in 1.46.2:** `betreuung:symbol` liefert das Menüsymbol samt Farbe aus den Metadaten (Institution: Gebäude,
    gelb; Kontakt: Ausweis, blau). Es steht vor den Beteiligten in den Stammdaten der Person und im Stammdaten-Panel des
    Vorgangs; der Dialog „Beteiligte/r“ nutzt dasselbe Kontaktsymbol. Im Browser geprüft (Erika Beispiel, Reiter
    Wohnen und Gesundheit, Vorgang).
23. **Adressen in Google Maps und Apple Karten öffnen** (S).
    *Ist:* nirgends Kartenlinks.
    *Plan:* an der Anschrift von Person, Institution und Kontaktperson, am Ort eines Termins und in Unterwegs zwei kleine
    Links „Google Maps“ und „Apple Karten“, Adresse URL-kodiert. Es werden keine Daten an die Kartendienste gesendet,
    solange niemand klickt.
    *Prüfkriterium:* Links öffnen die richtige Adresse; ohne Anschrift erscheinen sie nicht.
    **Erledigt in 1.46.3:** `betreuung:karten` baut die Links an einer Stelle.
    - Eingebunden am Adressfeld (global: Person, Kontakt, Postanschrift), an der Hausanschrift der Institution
      (eigene EspoCRM-Ansicht) und am Ort eines Termins, jeweils nur in der Detailansicht.
    - In Unterwegs als Knöpfe; der bisherige OpenStreetMap-Link vom Server entfällt.
    - Im Browser geprüft: Person, Institution, Kontakt, Unterwegs, Testtermin (danach entfernt); ohne Anschrift keine
      Links. Test `tests/js/karten-test.cjs`.
24. **Auswahllisten der Stammdaten prüfen und ergänzen** (S–M).
    *Ist:* 66 Auswahlfelder an der Person sind gut gefüllt. Es fehlen:
    - ein Bereich **Finanzen** in den Stammdaten: Einkommensarten (Rente, Erwerbsminderungsrente, Bürgergeld,
      Grundsicherung, Hilfe zum Lebensunterhalt, Wohngeld, Kindergeld, Erwerbseinkommen, Werkstattlohn), Schulden,
      Pfändungen, P-Konto; Schulden stehen bisher nur als Aufgabenvorlage;
    - Freitext statt Auswahl bei Religion/Konfession und Staatsangehörigkeit;
    - eine Grundliste für Medikamente (wie bei Allergien und Hilfsmitteln) – nur Wirkstoffgruppen, keine Dosierungen;
    - beim Termin die Kontaktarten „Telefonat“, „Begleitung“, „Fallkonferenz/Hilfeplangespräch“ (siehe 25).
    *Plan:* Liste der Ergänzungen dem Nutzer vorlegen, dann eintragen. Bestehende Freitextwerte bleiben erhalten:
    Was nicht in der Liste steht, wird bei der Installation ergänzt, nicht verworfen.
    *Prüfkriterium:* keine vorhandenen Werte gehen verloren (Zählung vor und nach der Installation).
    **Erledigt in 1.46.4** (Auswahl des Nutzers: alle vier; Finanzen abgeleitet statt eigener Felder):
    - **Finanzen:** Schulden, Pfändung, Insolvenz und P-Konto stehen schon im Vermögen. Darum keine neuen
      Personenfelder, sondern:
      - Feld **Leistungsart** an jeder Einnahme (nur bei Einnahmen sichtbar). Vorhandene Einnahmen werden nach dem
        Namen eingeordnet, nur wenn eindeutig (Migration `Leistungsarten`).
      - Panel **Finanzen auf einen Blick** im Reiter Finanzen, gelesen aus Zahlungen und Vermögen (`Finanzen\Ueberblick`):
        Einkommensarten mit Monatsbetrag, Schulden mit Pfändung/Insolvenz, P-Konto bzw. Girokonto ohne P-Konto.
    - **Religion, Staatsangehörigkeit:** erweiterbare Auswahl (Suchfeld mit „+“). Vorhandener Freitext wird als
      Auswahlwert ergänzt (Migration `FreitextInAuswahl`); in den Daten war noch nichts eingetragen.
    - **Medikamente:** Grundliste mit 23 Wirkstoffgruppen, ohne Dosierung.
    - **Kontaktarten am Termin:** Telefonat, Begleitung, Fallkonferenz/Hilfeplangespräch. Sie werden auch in eine
      eigene, im Büro erweiterte Liste eingetragen.
    - Geprüft: `tests/finanzueberblick-test.php`, `tests/einstellungen-test.php`; im Browser Panel, Zahlungsmaske
      (Leistungsart nur bei Einnahme), Staatsangehörigkeit als Suchfeld.
25. **Persönliche Kontakte: ein Objekt für Termin, Telefonat und Aktennotiz; eigener Reiter an der Person** (M).
    *Ist:* Termin (Meeting) hat Kontaktart, Ort, Anwesende, Eindruck; Anruf (Call) hat keine eigenen Felder. Beide
    haben 0 Einträge. Aktennotizen entstehen als Dokument (2 vorhanden). An der Person gibt es keinen Reiter dafür,
    nur „Letzter persönlicher Kontakt“.
    *Empfehlung:* Termin wird das eine Objekt; Anruf verschwindet aus Menü und Masken (keine Daten betroffen).
    - Neue Kontaktarten **Telefonat** und **Aktennotiz**.
    - Neues Feld **mit wem**: mit der betreuten Person, oder für sie mit Dritten (Beteiligte aus dem Adressbuch).
    - Der Reiter **Persönliche Kontakte** an der Person zeigt alles chronologisch, mit Filter „mit der Person“ und „für
      die Person“. Dort gibt es auch die Schnellerfassung (Hausbesuch, Telefonat, Aktennotiz).
    - „Letzter persönlicher Kontakt“ zählt nur Kontakte mit der Person.
    *Zu klären* (Glossar): „Kontakt“ allein ist dort der Adressbucheintrag. Vorschlag für die Oberfläche: Objekt
    „Kontaktnachweis“, Reiter „Persönliche Kontakte“, „Aktennotiz“ als Art.
    *Bestand:* Die 2 Aktennotiz-Dokumente bleiben Dokumente; neue Aktennotizen entstehen als Kontaktnachweis.
    Vor dem Bau ADR „Kontaktnachweis statt Termin/Anruf“.
    *Prüfkriterium:* Jahresbericht Abschnitt 6.1 (persönliche Kontakte) und 6.2 (Kooperation mit Dritten) lassen sich
    aus dem Reiter füllen; Kalender zeigt weiter alle Termine.
    **Erledigt in 1.48.0** (Entscheidungen 10.12.2026: Termin wird das eine Objekt, Name „Kontaktnachweis“, Warnung nur
    für Kontakte mit der Person; ADR 0019):
    - Termin heißt „Kontaktnachweis“. Neu sind die Art „Aktennotiz“, das Feld „mit wem“ (mit der Person / für die Person)
      und „Gesprächspartner/in“ (Institution oder Kontakt, nur bei „für die Person“).
    - „Anruf“ ist aus Menü, Schnellerfassung und Aktivitäten verschwunden (einmalig, Merker); alte Anrufe zählen weiter.
    - „Letzter persönlicher Kontakt“ zählt nur Kontakte mit der Person, ohne Aktennotizen.
    - Reiter **Persönliche Kontakte** an der Person: Liste mit Filtern (alle, mit, für, Aktennotizen) und Schnellerfassung
      (Hausbesuch, Telefonat, Telefonat für die Person, Aktennotiz). Dienst `Kontakte\Kontaktnachweise`, Route
      `person/:id/kontaktnachweise`.
    - Bericht: `{{kontakte}}` nur mit der Person (6.1), neu `{{kooperation}}` und `{{kooperation.anzahl}}` (6.2, mit
      Gesprächspartner).
    - Dabei behoben: Bezugsfelder mit Art (z. B. „Bezieht sich auf“) zeigten ohne gespeicherten Wert die letzte Art der
      Liste statt der vorgesehenen. Jetzt ist „Betreute Person“ vorbelegt, wenn möglich, sonst die erste Art.
    - Geprüft: `tests/kontakte-test.php`, `tests/berichte-test.php` (zuerst rot); im Browser an Erika Beispiel
      (Schnellerfassung, Gesprächspartner, Filter), Testeinträge danach entfernt.
26. **Gesprächsführungen: Erstgespräch schreibt Stammdaten, dazu Jahresbericht- und Stammdaten-Gespräch** (L).
    *Ist:* Das Erstgespräch speichert die Sicht der Person (13 Felder), Akut-Themen als Vorgänge/Aufgaben und den Termin.
    Die Stammdaten (Merkmale je Bereich) und die Auswahlfelder der Person füllt es nicht.
    *Plan:* ein gemeinsamer Gesprächsablauf, gesteuert über Metadaten (`betreuungGespraeche.json`), mit drei Leitfäden:
    - **Erstgespräch**: wie bisher, zusätzlich je Bereich die Stammdaten-Felder zum Ausfüllen.
    - **Jahresbericht-Gespräch**: Fragen entlang der Berichtsgliederung (1–7). Dabei getrennt erfasst: Sicht der Person,
      eigene Beobachtung, fachliche Einschätzung. Vorjahresantworten sind sichtbar, Ergebnis über Platzhalter direkt in
      den Jahresbericht (Punkt 6).
    - **Stammdaten aktualisieren**: geht die Bereiche durch, zeigt den aktuellen Wert, bestätigen oder ändern. Änderungen
      laufen über die Merkmale, damit der Verlauf „gültig ab“ erhalten bleibt.
    Jedes Gespräch legt einen Kontaktnachweis (Punkt 25) mit Protokoll an. Hängt von 24 und 25 ab.
    *Prüfkriterium:* Nach einem Jahresbericht-Gespräch an Erika Beispiel ist der Berichtsentwurf in 1–7 vorbefüllt;
    Stammdaten-Änderungen stehen im Änderungsprotokoll.
    *Entscheidungen 10.12.2026:* Antworten des Jahresbericht-Gesprächs am Kontaktnachweis (kein neues Objekt);
    Änderungen wie in den Karten (Felder direkt, Einschätzungen als neuer Stand); Ablauf Schritt für Schritt.
    Umsetzung in drei Schritten (a–c).
    **26a erledigt in 1.49.0:**
    - Gemeinsamer Gesprächsablauf (`views/modals/gespraech`) mit Schritten, Fortschritt, Zurück/Weiter und Entwurf im
      Browser; Dienst `Gespraeche\Gespraech`, Route `person/:id/gespraech/:leitfaden`.
    - Leitfaden **Stammdaten aktualisieren** (Aktion an der Person): je Bereich die Karten-Zeilen mit Feldern und
      Einschätzung.
    - Gespeichert werden nur geänderte, erlaubte Felder (Änderungsprotokoll). Eine geänderte Einschätzung wird ein neuer
      Stand ab heute (Quelle „P“), der alte endet gestern.
    - Auf Wunsch entsteht ein Kontaktnachweis mit Zusammenfassung; neues Feld „Gesprächsführung“ am Kontaktnachweis.
    - Geprüft: `tests/gespraeche-test.php` (zuerst rot); im Browser an Erika Beispiel (Schritte, Entwurf fortsetzen,
      Speichern), danach zurückgenommen.
    **26b erledigt in 1.50.0:**
    - Leitfaden **Jahresbericht-Gespräch** (Aktion an der Person) nach der Berichtsgliederung 1–7. Die Abschnitte mit
      Titel, Hinweis, Perspektiven und Akte-Angaben stehen in `metadata/app/betreuungGespraeche.json`; der
      Vorlagen-Generator liest die Hinweise von dort (eine Quelle).
    - Je Abschnitt die vorgesehenen Perspektiven, die Vorjahresantwort („übernehmen“) und Akte-Werte (z. B.
      Kontakte, Ziele); im Abschluss die Einschätzung 7.3, vorbelegt aus dem Vorjahr.
    - Die Antworten stehen am Kontaktnachweis (Feld `gespraech`). `Gespraeche\Berichtsgespraech` liefert
      `{{gespraech.<nr>}}`, `{{gespraech.<nr>.<perspektive>}}` und `{{gespraech.kasten.0–4}}` aus dem letzten Gespräch
      im Berichtszeitraum. Die Vorlage Jahresbericht enthält sie, dazu neu die Kooperationsliste unter 6.2.
    - Geprüft: `tests/gespraeche-test.php` erweitert (zuerst rot); im Browser an Erika Beispiel durchgespielt;
      Jahresbericht-Vorlage mit Erikas Platzhaltern gefüllt (Antwort 1.1, Kästchen ■), danach zurückgenommen.
    **26c erledigt in 1.51.0 – Punkt 26 damit abgeschlossen:**
    - Das Erstgespräch hat am Ende den Schalter „Danach die Stammdaten erfassen“ (vorbelegt). Nach dem Speichern öffnet
      sich der Ablauf „Stammdaten erfassen (Erstgespräch)“.
    - Dessen Änderungen werden am Kontaktnachweis des Erstgesprächs vermerkt, ohne zweiten Kontaktnachweis. Ein fremder
      Kontaktnachweis wird abgelehnt (Server und Rechteprüfung).
    - Erstgespräche tragen die Gesprächsführung „Erstgespräch“, auch im Bestand.
    - Geprüft: `tests/gespraeche-test.php` (zuerst rot); im Browser an Erika Beispiel (Erstgespräch → Stammdaten →
      ein Kontaktnachweis), Erika danach aus einem Schnappschuss wiederhergestellt.
27. **Unterwegs: Dokumente scannen** (M).
    *Ist:* „Foto aufnehmen“ lädt das Kamerabild unverändert hoch.
    *Plan:* Scan-Modus im Browser mit OpenCV.js, lokal in der Erweiterung ausgeliefert (kein CDN, keine Daten nach
    außen):
    - Kanten erkennen und von Hand nachziehen;
    - Perspektive entzerren, Kontrast, wahlweise Schwarzweiß;
    - mehrere Seiten zu einem PDF.
    Das PDF geht in den Posteingang mit Personen-Tag; OCR macht paperless. Fotos ohne Scan bleiben möglich.
    *Zu prüfen:* Ladezeit auf dem Handy (OpenCV.js ca. 8 MB, nur beim ersten Scan laden); Kamera über
    Dateiauswahl braucht kein HTTPS.
    *Prüfkriterium:* schräg fotografierter Brief wird gerade, lesbar und in paperless durchsuchbar.
    **Erledigt in 1.56.0:**
    - Knopf **Dokument scannen** in Unterwegs (`views/unterwegs/scan`, `betreuung:scanner`).
    - OpenCV.js 4.10 unverändert unter `lib/opencv` (mit Lizenz und Herkunft); geladen erst beim ersten Scan.
    - Ecken über Kanten und größtes Viereck, Griffe zum Nachziehen; Entzerren, dann Schwarzweiß (adaptiver
      Schwellwert), Graustufen oder Farbe.
    - Der Server baut das PDF ohne Bibliothek (`Unterwegs\ScanPdf`, eine A4-Seite je Bild) und legt es mit dem
      Personen-Tag in den paperless-Posteingang (`Unterwegs\Scan`), ohne paperless als Dokument in die Akte.
    - Geprüft:
      - `tests/scan-test.php`: PDF gültig laut qpdf, Ablehnung kaputter Seiten, Weg ohne paperless.
      - Im Browser in Handygröße an Erika mit einem künstlichen, schrägen Foto: Ecken auf 2 px genau, entzerrte Seite.
        In paperless kam ein durchsuchbarer Text mit Tag Erika und Posteingang an; danach entfernt.
      - Nicht geprüft: echte Handykamera und Ladezeit im Mobilfunk.
28. **IBAN an Personen, Institutionen und Kontaktpersonen; Zuordnung im Kontoimport** (M).
    *Ist:* IBAN gibt es nur an der Abrechnungsvorlage und an der Buchung (aus dem Kontoauszug). Konten der Person
    (Vermögen) haben „Nummer“, keine geprüfte IBAN.
    *Plan:*
    - IBAN-Liste an Institution und Kontaktperson (mehrere möglich), IBAN am Konto der Person;
    - Prüfung mod 97 und einheitliche Schreibweise;
    - der Kontoimport ordnet die Gegenseite einer Buchung über die IBAN zu (Feld „Gegenseite“ als Verknüpfung) und
      schlägt das Konto der Person über die eigene IBAN vor;
    - eine unbekannte IBAN kann direkt an einen Adressbucheintrag gehängt werden.
    *Bestand:* Ist „Nummer“ am Konto eine gültige IBAN, wird sie übernommen; vorhandene Buchungen werden einmal
    nachträglich zugeordnet.
    *Prüfkriterium:* Kontoauszug von Erika Beispiel mit Miete und Rente: Vermieter und Rentenversicherung erkannt.
    **Erledigt in 1.53.0** (Entscheidungen 10.12.2026: Liste mehrerer IBANs an Institution/Kontakt; IBAN der Person über
    ihre Konten im Vermögen):
    - Feld **IBANs** an Institution und Kontakt, Feld **IBAN** am Vermögensposten (aus einer gültigen „Nummer“
      übernommen). Von Hand eingetragene IBANs werden auf die Prüfziffer geprüft und kompakt gespeichert; angezeigt
      werden sie in Vierergruppen (`Finanzen\Iban`).
    - Kontoimport: Die Gegenseite einer Buchung wird über die IBAN verknüpft (Feld „Gegenseite im Adressbuch“:
      Institution, Kontakt oder betreute Person über ihr Konto), nur bei eindeutigem Treffer (`Finanzen\IbanZuordnung`).
      Die Konto-Erkennung beim Import und die Umbuchungen nutzen die IBAN am Konto.
    - Buchungsliste: zeigt die Gegenseite mit Symbol. Eine unbekannte IBAN lässt sich per „zuordnen: Institution ·
      Kontakt“ an einen Eintrag hängen; alle Buchungen mit dieser IBAN folgen.
    - Bestand: Migration `Ibans` (IBAN aus „Nummer“, vorhandene Buchungen zuordnen).
    - Geprüft: `tests/iban-test.php` (zuerst rot); im Browser mit Testkonto an Erika (Erkennung AOK, Zuordnen an Anna
      Beispiel), danach zurückgesetzt.
29. **Vertretung: Übergabe automatisch dokumentieren** (M).
    *Ist:* Vertretung gibt Team-Rechte auf Zeit und zeigt die offenen Aufgaben; was in der Vertretung geschah, wird
    nicht zusammengefasst.
    *Plan:* **Übergabebericht** je Vertretung, aus vorhandenen Daten erzeugt statt eigens mitgeschrieben. Erfasst wird,
    was die vertretende Person im Zeitraum in den vertretenen Akten getan hat:
    - Aufgaben angelegt oder erledigt, Kontaktnachweise, Dokumente und Briefe, E-Mails;
    - Zuordnungen im Posteingang;
    - Änderungen an Stammdaten (aus dem Änderungsprotokoll).
    Darstellung je Akte als Panel an der Vertretung und als PDF in jeder Akte. Bei Ende der Vertretung bekommt die
    vertretene Person eine Benachrichtigung mit Link.
    *Prüfkriterium:* Test mit Vertretung über drei Tage, Aktionen davor, darin und danach: nur die mittleren erscheinen.
    **Erledigt in 1.52.0:**
    - `Vertretung\Uebergabe` liest je Akte der vertretenen Person (zuständig), was die Vertreter:in im Zeitraum getan
      hat: Aufgaben angelegt und erledigt, Kontaktnachweise (auch an Vorgängen), Dokumente, gesendete E-Mails,
      Einschätzungen und Änderungsprotokoll. Er wird gelesen, nicht mitgeschrieben, gilt also rückwirkend.
    - Panel „Übergabebericht“ an der Vertretung; „Als PDF ablegen“ erzeugt **ein** Dokument der vertretenen Person,
      verknüpft mit allen Akten des Berichts (statt eines PDF je Akte).
    - Beim Ende der Vertretung bekommt die vertretene Person eine Benachrichtigung mit der Zahl der Einträge.
    - Geprüft: `tests/uebergabe-test.php` (zuerst rot: davor/danach, andere Personen, fremde Akten ausgeschlossen);
      im Browser mit einer Test-Vertretung (Panel, PDF-Inhalt, Verknüpfung), danach entfernt.
30. **E-Mail, Fax und eBO als Dokumenttyp in paperless** (S–M; die Eingangswege selbst in 34).
    *Ist:* paperless hat die Dokumenttypen Bericht, Bescheid, E-Mail, Rechnung. Die Mail-Ablage
    (`Email/Archiv.php`) setzt **keinen** Dokumenttyp, auch nicht für die EML.
    *Plan:*
    - Die EML bekommt Typ „E-Mail“, Anhänge erben den Eingangsweg.
    - „Fax“ wird erkannt über die Absenderadresse des Fax-zu-Mail-Dienstes und „eBO“ über die Weiterleitung des
      eBO-Programms (ADR 0017: eBO selbst bleibt außerhalb). Beide Absender sind in den Einstellungen hinterlegt;
      fehlende Typen werden angelegt.
    *Prüfkriterium:* je eine Test-Mail der drei Wege landet mit richtigem Typ in paperless.
    **Erledigt in 1.54.0:**
    - Administration → E-Mail → **Eingangswege (Fax, eBO)**: Absenderregeln je Weg (genaue Adresse oder `@domain`);
      leer, solange es keinen Anbieter gibt.
    - `Email\Eingangsweg` bestimmt den Weg einer abgerufenen Mail. Die EML in paperless bekommt den Dokumenttyp „E-Mail“,
      „Fax“ oder „eBO“ (fehlende Typen werden angelegt), der Titel bei Fax/eBO „Fax: …“ bzw. „eBO: …“.
    - Anhänge bekommen den Typ nur bei Fax und eBO, denn bei gewöhnlichen Mails erkennt paperless Bescheid, Rechnung …
      selbst (Abweichung vom Plan „Anhänge erben den Eingangsweg“).
    - Bestand: Die eine schon abgelegte Mail hat den Typ „E-Mail“ bekommen (Migration `Dokumenttypen`, einmalig).
    - Geprüft: `tests/eingangsweg-test.php` (zuerst rot); im Browser die Einstellungsseite (Regel gespeichert, danach
      entfernt); in paperless den Typ der abgelegten Mail. Nicht geprüft: eine echte Fax- oder eBO-Mail (kein Anbieter).
31. **Eine Anmeldung für EspoCRM, paperless und ONLYOFFICE** (L, Entscheidung nötig).
    *Ist:* ONLYOFFICE hat keine eigenen Benutzer; es öffnet Dateien nur über das CRM (signiert), ist also schon
    abgedeckt. paperless hat eigene Konten (`admin`, `claude`), getrennt von EspoCRM.
    *Wege:*
    - (a) **Gemeinsamer Anmeldedienst (OpenID Connect)** als weiterer Docker-Dienst. EspoCRM kann OIDC eingebaut,
      paperless über seine Social-Login-Einstellungen. Ein Benutzername, ein Passwort, 2-Faktor an einer Stelle.
    - (b) **Benutzerabgleich ohne Anmeldedienst:** Das CRM legt paperless-Konten mit gleichem Namen und passenden Rechten
      an. Das Passwort bleibt aber getrennt, denn EspoCRM speichert nur Prüfsummen.
    - (c) paperless nur noch über das CRM nutzen: Vorschau und Suche im CRM, die paperless-Oberfläche nur für Admins.
    *Empfehlung:* (a), dazu (c) für den Alltag. Vor dem Bau Auswahl des Anmeldedienstes (leicht, selbst gehostet)
    und ADR.
    *Prüfkriterium:* Anmeldung einmal, danach paperless ohne zweite Anmeldung; Sperren des Kontos sperrt beide.
    **Entschieden 11.12.2026: Pocket ID** (ADR 0020). **Gebaut in 1.60.0, Einrichtung durch den Nutzer offen:**
    - Dienst `pocket-id` (v3.0.0, ghcr.io) in `tools/dienste/compose.yaml`, nur `127.0.0.1:1411`; `INTERNAL_APP_URL`
      gibt paperless die Adresse im Docker-Netz, Schlüssel ergänzt das Installationsskript in `dienste.env`.
    - paperless: allauth `openid_connect`, Konten bei der ersten Anmeldung, Gruppe `betreuung-admin` (intern `betreuung_admin`) → Superuser; ohne
      Einrichtung leere Werte, paperless läuft wie bisher.
    - EspoCRM: `Tools/Anmeldung/Oidc` (Einstellungen aus dem Discovery-Dokument, interne Adressen auf die des
      Ausstellers umgesetzt), `tools/anmeldung.php einschalten|zurueck`.
    - `tools/anmeldung-einrichten.sh` führt durch Passkey, Gruppe und die beiden Apps; `--zurueck` stellt beides zurück.
    - Geprüft: `tests/anmeldung-test.php`; Pocket ID läuft, paperless erreicht `pocket-id:1411`, EspoCRM die
      Schlüssel unter `localhost:1411`. `tools/browser.mjs` klappt bei OIDC das Passwortformular für Admins auf.
    - **1.60.1 – vom Nutzer eingerichtet (11.12.2026):** Anmeldung per Passkey in paperless (vorhandenes Konto `admin`
      verbunden, Superuser) und im CRM (`kunze`) gelingt. Beim Einrichten behoben: Rücksprung mit `https://` aus
      paperless, PKCE, Bereich `groups`, Gruppenname mit Unterstrich, Adresse der Ersteinrichtung; Abmelden im CRM
      bleibt im CRM (sonst hing man in Pocket ID fest).
    - Offen: Sperren eines Benutzers in Pocket ID im Alltag prüfen (Prüfkriterium „sperrt beide“).
33. **Menüpunkt „Organisation“ mit Reitern** (M).
    *Ist:* Im Menü stehen Vergütungsabrechnungen, Registrierung, Vertretungen und Auswertungen einzeln. Die
    Bestandsliste (halbjährliche Meldung an die Stammbehörde) ist nur ein Knopf in der Personenliste. Die Registrierung
    ist eine gewöhnliche Liste mit Nachweisdaten. Die Vergütungseinstufung ist ein Textfeld.
    *Plan:* eine Seite `#BetreuungOrganisation` als ein Menüpunkt mit fünf Reitern. Die Einzelpunkte verschwinden aus
    dem Menü, ihre Listen bleiben über die Reiter und Links erreichbar.
    - **Registrierung:** eigene Registrierung als Übersicht statt Liste.
      - Nachweise mit Ablaufdatum (Haftpflicht, Führungszeugnis, Auskunft Schuldnerverzeichnis, Sachkunde,
        Fortbildungen) und Warnung vor Ablauf.
      - **Mitteilungspflichten** nach § 25 BtOG (Straf-/Ermittlungs-, Insolvenzverfahren, Änderungen der Angaben) als
        Prüfliste mit Datum der Mitteilung.
      - **Eingruppierung** nach § 8 VBVG als Auswahl (Vergütungstabelle A/B/C) mit Bescheid und Datum. Sie liefert
        die Vergütungsabrechnung (statt Textfeld; vorhandener Text wird zugeordnet oder bleibt als Bemerkung).
    - **Meldepflichten:** Bestandsliste nach Stichtag (bisheriger Dialog) mit Verlauf der abgegebenen Meldungen und
      der Aufgabe „Meldung an die Stammbehörde“; Jahresbericht- und Rechnungslegungsfristen bleiben in der Akte.
    - **Vergütungsabrechnungen:** Liste mit Filtern (Entwurf, beantragt, festgesetzt, bezahlt) und Summen.
    - **Auswertung:** die bisherige Seite.
    - **Vertretung:** die bisherige Liste mit Übergabeberichten (29).
    *Rechte:* Jeder Reiter folgt den bisherigen Rechten; wer einen Bereich nicht sehen darf, sieht den Reiter nicht.
    *Prüfkriterium:* Menü hat einen Punkt „Organisation“; alle bisherigen Funktionen sind von dort erreichbar
    (Browser); die Lesen-Rolle sieht nur ihre Reiter.
    *Entscheidungen 10.12.2026:* Mitteilungen als eigenes Objekt; Eingruppierung als Vergütungsstufe 1/2 (seit dem
    VBVG 2026 nur zwei Stufen) mit Vorschlag der Abrechnungsvorlage. Umsetzung in drei Schritten (a–c).
    **33a erledigt in 1.47.0:**
    - „Vergütungsstufe (§ 8 VBVG)“ an der Registrierung ist eine Auswahl Stufe 1/2 statt Text, dazu das Feld
      „Feststellungsbescheid“ (Dokument).
    - Neuer Vorgang „Rechtliche Betreuung“ ohne Vorlage: Vorlage für Berufsbetreuer dieser Stufe, die neueste aktive
      (`Verguetung\Vorlagenvorschlag`, Hook am Vorgang). Gewählte Vorlagen und bestehende Vorgänge bleiben.
    - Bestand: keine Registrierung vorhanden. Test `tests/eingruppierung-test.php` (zuerst rot).
    **33b erledigt in 1.47.1:**
    - Neues Objekt „Mitteilung an die Stammbehörde“ (Anlass, eingetreten am, mitgeteilt am, Nachweis) als Panel an der
      Registrierung.
    - Aufgaben dazu:
      - Eine offene Mitteilung erzeugt die Aufgabe „unverzüglich“, fällig nach 7 Tagen.
      - Erledigen der Aufgabe setzt „mitgeteilt am“; „mitgeteilt am“ erledigt die Aufgabe, Löschen bricht sie ab.
    - Erledigte Pflichtaufgaben (Nachweise alle drei Jahre, VBVG-Ergebnis, Bestandsmeldung) erscheinen als Mitteilung
      im Verlauf.
    - Rechte wie bei der Registrierung, Glossar ergänzt.
    - Geprüft: `tests/mitteilungen-test.php` (zuerst rot); im Browser an einer Test-Registrierung (danach entfernt).
    **33c erledigt in 1.47.2:**
    - Menüpunkt **Organisation** (`#BetreuungOrganisation`, Reiter in `clientDefs.BetreuungOrganisation.reiter`, nur mit
      Leserecht sichtbar, Reiter in der Adresse). Er ersetzt die Einzelpunkte Vergütungsabrechnungen, Registrierung,
      Vertretungen und Auswertungen, einmalig je Installation.
    - **Registrierung:** Karten mit Stammbehörde, Vergütungsstufe, Fristen (rot fällig, gelb im Vorlauf), offenen und
      letzten Mitteilungen; „Mitteilung erfassen“.
    - **Meldepflichten:** offene Bestandsmeldungen, „Bestandsliste erstellen“, abgegebene Meldungen.
    - **Vergütungsabrechnungen** und **Vertretung** als gewohnte Listen, **Auswertung** wie bisher.
    - Dabei behoben: Der Upgrade-Schritt aus 1.6 trug „Vergütungsabrechnungen“ und „Abrechnungsvorlagen“ bei jeder
      Installation wieder ein, sobald beide im Menü fehlten. Er greift jetzt nur noch vor „Vorlagen“/„Organisation“.
    - Geprüft: Menü-Tests in `tests/einstellungen-test.php` (zuerst rot, auch der Fehler), zwei Installationen
      hintereinander; alle Reiter im Browser. Nicht im Browser geprüft: eine Rolle mit weniger Rechten.
34. **Fax und eBO über das E-Mail-Programm, Brücke zu Outlook** (M, Prüfung zuerst).
    *Ist:* Mails holt EspoCRM selbst ab (Postfach in EspoCRM), paperless hat keine Mailkonten. Fax gibt es nicht.
    Das eBO bleibt außerhalb, weil Programme registriert sein müssen (ADR 0017).
    *Wege:*
    - **Fax empfangen:** Ein Fax-zu-Mail-Dienst des Telefonanbieters liefert das Fax als PDF an eine eigene Adresse.
      Das CRM holt diese Mail wie jede andere ab, Absenderregel → Typ „Fax“ (30), PDF in den Posteingang.
    - **Fax senden:** „Als Fax senden“ neben „Als E-Mail senden“ am Brief. Je nach Anbieter als Mail an
      `<nummer>@<anbieter>` (Mail-zu-Fax, ohne neue Schnittstelle) oder über dessen Web-Schnittstelle. Sendebericht
      (Rückmeldung per Mail) wird der Akte zugeordnet.
    - **eBO empfangen:** Das zugelassene eBO-Programm bleibt der Kanal. Brücke je nach Programm:
      - (1) Ablageordner des Programms → paperless-Eingangsordner mit Tag „eBO“;
      - (2) Weiterleitung oder Benachrichtigung per Mail → Absenderregel, Typ „eBO“;
      - (3) Programme mit Outlook-Anbindung legen Nachrichten ins Postfach → Abruf wie (2).
      Senden bleibt im eBO-Programm. Das CRM erzeugt das PDF, der Versand wird als Kontaktnachweis/Dokument
      vermerkt.
    - **Outlook:**
      - Abruf des Exchange-/Microsoft-365-Postfachs per IMAP. Zu prüfen: Anmeldung mit OAuth in EspoCRM 10 (Microsoft
        erlaubt kein Passwort mehr).
      - Dazu ein **Outlook-Add-in „In Akte ablegen“**: Office-Add-in aus HTML/JS, vom CRM ausgeliefert, braucht HTTPS.
        Es liest die geöffnete Mail als EML und schickt sie an die bestehende Zuordnung (Aktenzeichen, Absender,
        Beteiligte) mit Auswahl der Akte. Läuft in Outlook für Windows, Mac und Web.
    *Stand 10.12.2026:*
    - **Anbieter:** Noch kein Fax- und kein eBO-Anbieter gewählt. Darum wird alles **anbieterneutral** gebaut:
      Absenderregeln (Adresse oder Muster → Typ Fax/eBO) und die Mail-zu-Fax-Adresse stehen in den Einstellungen, nicht
      im Code. Geprüft wird mit simulierten Mails. Bei der Wahl des Anbieters auf Fax-zu-Mail mit PDF achten, und beim
      eBO-Programm auf Weiterleitung per Mail oder einen Ablageordner.
    - **Mail:** Möglich sind Gmail, Outlook.com, Microsoft 365 und selbst gehostetes IMAP.
      **Korrektur 11.12.2026:** EspoCRM 10 hat OAuth-Anbieter, OAuth-Konten mit Token-Erneuerung (`Tools\OAuth`) und
      im Mail-Kern XOAUTH2 – aber **keine Verbindung zwischen Postfach und OAuth-Konto**. Die Felder `imapHandler`/
      `smtpHandler` am Postfach sind nur für Handler-Klassen von Erweiterungen (bei EspoCRM die kostenpflichtigen
      Google- bzw. Outlook-Integrationen). Für Gmail, Outlook.com und Microsoft 365 braucht es also einen eigenen
      kleinen Baustein: Handler für IMAP und SMTP, die das Token aus einem OAuth-Konto holen, und die Auswahl des
      OAuth-Kontos am Postfach. Gebaut wird er, sobald der Anbieter feststeht (Entscheidung des Nutzers 11.12.2026:
      Add-in und OAuth erst dann); bis dahin keine Anleitung, die nicht funktioniert.
      - Gmail, Outlook.com und Microsoft 365 brauchen je eine App-Registrierung beim Anbieter (Google Cloud bzw. Microsoft
        Entra). Dafür kommt eine Schritt-für-Schritt-Anleitung in `docs/`.
      - Selbst gehostetes IMAP läuft schon heute mit Passwort.
    - **Outlook-Add-in:** Es geht nur mit Outlook.com und Microsoft 365. Dafür braucht das CRM eine HTTPS-Adresse, die von
      Outlook aus erreichbar ist. Darum baue ich es nach 31, wenn der Zugang von außen geklärt ist; vorher reicht
      Drag-and-Drop (35).
    *Prüfkriterium:* Test-Fax und Test-Nachricht des eBO-Programms erscheinen mit richtigem Typ in der richtigen Akte;
    eine Mail aus Outlook landet per Add-in in der Akte.
    **Fax senden erledigt in 1.61.0** (anbieterneutral):
    - Einstellung **Mail-zu-Fax-Adresse** unter Administration → E-Mail → Eingangswege, Muster mit `{nummer}`
      (international ohne +) oder `{national}`; leer blendet alles aus.
    - „Als Fax senden“ im Briefdialog und „Per Fax senden“ am Dokument: Empfänger sind die aktiven Beteiligten mit einer
      Telefonnummer der Art „Fax“; das Schreibfenster öffnet sich mit Mail-zu-Fax-Adresse, Aktenzeichen im Betreff und
      dem Dokument als PDF. Gesendet wird wie jede Mail aus der Akte.
    - Geprüft: `tests/fax-test.php`; im Browser an Erika bis zum Schreibfenster (Testmuster und Test-Faxnummer danach
      entfernt). Nicht geprüft: echter Versand und Sendebericht (kein Anbieter).
    *Offen:* Outlook-Add-in und OAuth-Postfächer, sobald der Mail-Anbieter feststeht.
35. **E-Mails per Drag-and-Drop in die Akte** (M).
    *Ist:* Mails kommen nur über das abgeholte Postfach in die Akte. Ablegen von Hand geht nur als Datei-Upload eines
    Dokuments, ohne Zuordnung von Absender und Datum.
    *Plan:* Ablagefläche an Person und Vorgang (Reiter Schriftstücke) und im Posteingang.
    - **Apple Mail** und **Outlook für Mac**: Beim Ziehen entsteht eine `.eml`-Datei.
    - **Outlook für Windows (klassisch)**: Beim Ziehen in Chrome/Edge entsteht eine `.msg`-Datei. Sie wird auf dem Server
      in EML umgewandelt; paperless liest kein `.msg`. Dazu eine kleine PHP-Bibliothek (MIT), Abwägung vor dem Einbau.
    - **Outlook im Web**: Ziehen liefert keine Datei. Dort hilft das Add-in (34) oder „Speichern unter“ und Ziehen.
    Die abgelegte Mail wird ein EspoCRM-E-Mail-Datensatz (Absender, Empfänger, Datum, Anhänge, Akte, Vorgang). Damit
    läuft sie durch die Ablage nach paperless wie abgeholte Mails (Plan 12). Doppelte Mails werden über die Message-ID
    erkannt.
    *Prüfkriterium:* je eine Mail aus Apple Mail und Outlook (Windows) per Ziehen abgelegt: richtiges Datum, Absender
    erkannt, Anhänge im Posteingang, kein Duplikat beim zweiten Ziehen.
    **Erledigt in 1.55.0** (Entscheidung 10.12.2026: erst nur .eml, .msg folgt mit dem Outlook-Add-in):
    - Ablagefläche im Panel **Schriftstücke** an Person und Vorgang („E-Mails (.eml) hierher ziehen“, Hervorhebung
      beim Ziehen; `betreuung:mail-ablage`, Route `email/ablegen`).
    - `Email\Ablage` liest die .eml mit EspoCRMs eigenem Mail-Import ein (Absender, Datum, Anhänge), prüft Duplikate
      vorab über die Message-ID und ordnet die Mail Person und Vorgang zu. Der Ablage-Job bringt sie wie abgerufene
      Mails nach paperless.
    - .msg und andere Dateien werden mit Hinweis abgelehnt. Nicht im Posteingang, denn dort fehlt die Person.
    - Dabei behoben:
      - Testgerüst gegen `LOCK TABLES` abgesichert. Der erste Testlauf hatte Testdaten festgeschrieben und paperless
        abgeschaltet; beides ist sofort bereinigt bzw. wieder eingeschaltet.
      - Umlaute in allen Fehlermeldungen (`lib/fehlertexte.js`).
    - Geprüft: `tests/email-ablage-test.php`; im Browser Ziehen einer .eml und einer .msg an Erika, danach entfernt.
      Nicht geprüft: echtes Ziehen aus Apple Mail bzw. Outlook. Das Ziehen ist im Browser nachgestellt.
36. **Gestaltung nach Apple-Vorbild** (M–L).
    *Geprüft:*
    | Quelle | Inhalt | Lizenz | Nutzen |
    |---|---|---|---|
    | `dickwu/apple-design-skill` | Prüf- und Bau-Skill auf Grundlage der Human Interface Guidelines, Web-Tokens `apple-style.css` (hell/dunkel), Kontrastprüfung | MIT | Hauptquelle: Tokens übernehmen, Skill zum Prüfen jeder Maske |
    | `mjmirza/apple-design-system` | Verzeichnis der HIG-Bausteine; lädt Schriften, SF Symbols und Vorlagen von Apple, verteilt selbst nichts | eigene (NOASSERTION) | nur Nachschlagen |
    | `alex-yelisieiev/apple-design-system` | macOS-HIG-Referenz als Skill | keine | nur Nachschlagen, nichts kopieren |
    | `sampaio-tech/iOS-design-system` | Flutter-Bibliothek (Cupertino) | MIT | nicht für Web; Maße und Farben als Vergleich |
    *Grenzen:* SF Pro und SF Symbols dürfen laut Apple-Lizenz nicht in eine Web-Anwendung eingebunden werden. Darum:
    Systemschrift (`-apple-system, BlinkMacSystemFont, …`, auf Mac/iPhone also SF), Symbole bleiben Font Awesome im
    ruhigeren Strich. Keine Apple-Logos oder -Namen in der Oberfläche.
    *Plan:* ein eigenes **EspoCRM-Thema „Betreuung“** (hell und dunkel, folgt der Systemeinstellung) statt Änderungen in
    jeder Maske:
    - Farben, Schriftgrößen, Abstände (8-Punkt-Raster), Radien und Schatten als CSS-Variablen aus den MIT-Tokens;
    - Seitenleiste durchscheinend wie macOS;
    - Listen wie iOS-Tabellen, gruppierte Formulare, Knöpfe in Systemblau, Kontrast nach WCAG AA.
    Die eigenen Masken (Posteingang, Unterwegs, Modals) nutzen danach nur noch diese Variablen; feste Farben (derzeit in 9
    Client-Dateien) werden ersetzt. Unterwegs bekommt iPhone-Maße (Tippflächen ab 44 pt, untere Leiste).
    *Vorgehen:* erst Musterseiten (Person, Posteingang, Unterwegs) als Entwurf zum Abnicken, dann das Thema ausrollen.
    Mit dem Apple-Design-Skill prüfen; Screenshots hell/dunkel, Desktop/iPhone.
    *Prüfkriterium:* Kontrastprüfung ohne Fehler; keine fest eingetragenen Farben mehr in eigenen Masken (Test sucht
    `#hex` außerhalb des Themas); Nutzer nimmt die Musterseiten ab.
    **Schritt 1 erledigt in 1.57.0:** Thema **„Betreuung (hell/dunkel nach System)“** (`metadata/themes/Betreuung.json`,
    `css/thema.css`):
    - bindet EspoCRMs helles bzw. dunkles Thema per `@import … (prefers-color-scheme: …)` ein und überschreibt nur
      dessen CSS-Variablen;
    - Systemschrift, Systemblau, Karten ohne Rahmen mit Radius 14, Menü-Auswahl in Blau, durchscheinende Seitenleiste;
    - Text auf farbigem Grund in den kontraststarken Systemfarben.
    Geprüft:
    - `tests/js/thema-test.cjs`: 26 Text-/Hintergrund-Paare hell und dunkel ab 4,5:1, keine eingebundenen Apple-Schriften.
    - Musterseiten Person, Posteingang, Unterwegs hell/dunkel, Desktop/Handy (Claude-Konto; `tools/browser.mjs`
      kann jetzt `schema:dark|light`).
    **1.57.1:** Farben vom Nutzer abgenommen (10.12.2026). Thema ist bei der Installation einmal Standard
    (`betreuungThemaStandard`), mit dem Logo der Erweiterung (dunkle Fassung im dunklen Modus).
    **1.58.0 – Bedienelemente** (Wunsch des Nutzers; SwiftUI ist nur für native Apps, Baukästen wie Framework7/Ionic/
    Konsta bräuchten neues HTML, darum Puppertino (MIT) nur als Vorbild, kein fremder Code):
    - Nebenknöpfe hellgrau mit blauer Schrift, Fokusring in Systemblau;
    - Reiter als Segment-Steuerung, Ja/Nein-Felder als Umschalter (Kästchen in Listen bleiben);
    - höhere Eingabefelder, Menüs mit eingerückter Auswahl, Dialoge mit runden Ecken (auf dem Handy von unten);
    - klebende Knopfleiste beim Bearbeiten durchscheinend wie die Seitenleiste.
    Kontrasttest um Nebenknopf auf Seitengrund und gewähltes Segment erweitert.
    *Weitere Quellen (geprüft 11.12.2026):*
    | Quelle | Inhalt | Lizenz | Nutzen |
    |---|---|---|---|
    | `emilkowalski/skills` → `apple-design` | Bewegung und Gesten nach WWDC (Federn, Schwung, Unterbrechbarkeit), Materialien, Typografie, Barrierefreiheit | MIT | Regeln für Rückmeldung, Barrierefreiheit, Typografie |
    | `bowen31337/apple-design` | Glas-Materialien als CSS (Glanzkante, Haarlinie, Sättigung), Typo-Tabellen, Bausteine (Bottom Sheet, Segment, Toast, Popover) mit Motion/GSAP | **keine** – nichts kopieren | nur Anregung; Techniken selbst umsetzen |
    Nicht übernommen: Federanimationen und Gesten-Blätter (bräuchten Motion oder GSAP als neue Abhängigkeit, im
    Büroalltag mit Formularen kaum Nutzen), SVG-Lichtbrechung (nur Chromium, teuer).
    *Schritt 2 (Bedienelemente bis Ende abgenommen, offen):*
    - **Barrierefreiheit:** `prefers-reduced-motion` (Blatt blendet ein statt zu gleiten), `prefers-reduced-transparency`
      (Leisten deckend), `prefers-contrast: more` (echte Ränder); Ausweich-Hintergrund ohne `backdrop-filter`.
    - **Glas richtig:** Seitenleiste, klebende Knopfleiste und Kopfzeile mit heller Glanzkante oben, Haarlinie und
      weichem Schatten statt nur Unschärfe; Übergang zum Inhalt als Verlauf statt Trennlinie.
    - **Rückmeldung beim Drücken:** Knöpfe geben bei `:active` leicht nach (`scale(0.97)`), Tippverzögerung aus.
    - **Menüs aus ihrem Knopf heraus:** Dropdowns wachsen kurz vom auslösenden Knopf (`transform-origin`,
      `@starting-style`), ohne JavaScript.
    - **Typografie:** Laufweite je Größe (große Titel enger, kleine Schrift minimal weiter), Zeilenabstand umgekehrt
      zur Größe, `font-optical-sizing: auto`, Gewichte 400/500/600.
    - **Eigene Masken:** feste Farben auf Variablen umstellen (Test sucht `#hex` außerhalb des Themas).
    - **Unterwegs:** Tippflächen ab 44 pt, großer Titel, untere Leiste; Scan-Ecken behalten den Griffpunkt.
    *Prüfkriterium Schritt 2:* Kontrasttest grün; Aufnahmen hell/dunkel, Desktop/Handy, zusätzlich mit reduzierter
    Bewegung und Transparenz; Nutzer nimmt ab.
    **Schritt 2 erledigt in 1.59.0:**
    - Barrierefreiheit im Thema (alle drei Systemeinstellungen, Ausweich-Hintergrund ohne `backdrop-filter`).
    - Glas mit Glanzkante, Haarlinie und Schatten; Knöpfe geben beim Drücken nach; Menüs wachsen aus dem Knopf.
    - Typografie: Laufweite je Größe, `font-optical-sizing`.
    - Feste Farben in 13 Masken ersetzt. Dabei behoben: `var(--danger, …)`/`var(--warning, …)` gab es in EspoCRM nie,
      Warnfarben waren dadurch immer fest (im Dunkeln zu dunkel).
    - Unterwegs: großer Titel, Tippflächen ab 44 px, untere Leiste (Kontakt, Scannen, Foto, Hochladen) auf dem Handy,
      Scan-Ecken behalten den Griffpunkt.
    Geprüft:
    - Tests `farben-test`, `thema-test`.
    - Im Browser hell/dunkel, Handy, ohne Transparenz (Leiste deckend); Scan-Ecke folgt beim Ziehen um genau die
      Fingerbewegung.
    - Nicht geprüft: echtes iPhone (Sicherheitsbereich unten, Tippgefühl).
38. **Rückmeldungen 11.12.2026 (2):**
    - **Startseite** als sechs flache Panels und **Farbschema** je Bereich, Umschalter ohne Häkchen – erledigt in 1.65.0.
    - **Listen sortier- und filterbar** – erledigt in 1.66.0: alle Spalten der eigenen Listen sortierbar; Filterzeile in
      jeder Hauptliste (`betreuung:spaltenfilter`, eingehängt über `lib/spaltenfilter-start.js` an die Listenansicht
      von EspoCRM) mit Text in Teilen, Datum in Teilen, Zahlen mit Vergleich, Auswahl, Ja/Nein; Verknüpfungen über die
      IDs der passenden Datensätze (EspoCRM filtert nicht über `link.name`). Test `tests/js/spaltenfilter-test.cjs`.
    - **Volltextsuche** auf der Seite Dokumente über paperless – erledigt in 1.66.0 (`Dokumente\Volltext`, Wortteile
      per Sternchen, Ausschnitt notfalls aus dem Text, Zugriff wie im Panel Schriftstücke). Test `tests/volltext-test.php`.
    - **Scannen per TWAIN** – Entscheidung des Nutzers: NAPS2 mit Profil „In den Posteingang“ in den Eingangsordner
      (Anleitung im README), kein Eigenbau im Browser.
39. **Rückmeldungen 11.–14.12.2026 (Gestaltung, Menüs, Dokumenttyp)** – erledigt in 1.67.0–1.71.0:
    - 1.67.0 Abstände und Formen vereinheitlicht (Seitenkopf `betreuung:seitenkopf` für eigene Seiten, Reiter als
      Segment, Labels als Kapsel, Suchfeld rund, kleine Knöpfe 30 px, Name-Spalte ≥ 20 %).
    - 1.68.0 Spaltenfilter ohne Treffer: Tabelle und Filterzeile bleiben stehen („Filter leeren“); eingebettete Listen
      unter Organisation/Vorlagen ohne eigene Überschrift und Suchleiste.
    - 1.69.0 **Designvorgabe des Nutzers** (refero „Apple — Style Reference“, angepasst; Regeln in
      `docs/agent/oberflaeche.md`); ONLYOFFICE-Themen „Betreuung hell/dunkel“ (`tools/onlyoffice-thema.py`, einmal im
      Editor unter Anzeigen → Thema der Benutzeroberfläche wählen); paperless Titel/Logo/Akzentfarbe
      (`tools/paperless-gestaltung.sh`). `tools/browser.mjs` kann `maus:x,y` und `paperless:/pfad`.
    - 1.70.0 **Dokumenttyp** mit paperless in beide Richtungen (`Tools/Paperless/DokumenttypAbgleich`, Hook, Webhook
      „EspoCRM: Dokumenttyp“, nächtlicher Job); Filterzeile gleich hoch; „Institution anlegen“.
    - 1.71.0 **Funktionen aus „…“ sichtbar** (`clientDefs.<Bereich>.aktionen`, `betreuung:aktionsleiste`): Panel-Aktionen
      im Panelkopf, Gruppen Kontakt/Akte; „Neues Schreiben“ / „Datei hochladen“; „Firma“ → Institution überall.
    **Offen, wartet auf den Nutzer:**
    - NAPS2 installieren und mit echtem Scanner testen; Tests auf dem iPhone (Sicherheitsbereich, Tippgefühl).
    - **Fernzugriff – zurückgestellt (Entscheidung des Nutzers, 18.12.2026).** Stand der Überlegung:
      - **NetBird statt Tailscale:** Tailscale ist kostenlos nur für nicht-kommerzielle Nutzung; NetBird (Berlin,
        Server AGPL-3.0) kann über Pocket ID anmelden und lässt sich selbst betreiben. Start mit NetBird Cloud
        (bis 5 Nutzer kostenlos; Ort der Cloud mit dem AV-Vertrag bestätigen lassen), später Selbstbetrieb auf einem
        kleinen Mietserver möglich – nicht auf dem Webhosting (keine dauerhaften Dienste/UDP) und nicht auf dem
        Büro-Mac (wäre aus dem Internet erreichbar).
      - **Kern ist der feste Name, nicht der VPN:** Passkeys hängen an der Adresse (heute `localhost`). Nötig:
        Namen wie `buero.<domain>` auf die NetBird-Adresse des Macs (A-Einträge bei manitu), HTTPS-Zertifikate per
        DNS-01 – manitu hat keine Schnittstelle, darum einmaliger CNAME `_acme-challenge…` auf eine Hilfszone bei
        deSEC (acme.sh, Dienst in `compose.yaml`); Pocket ID, CRM, paperless, ONLYOFFICE und Mac-App auf die neuen
        Adressen, `localhost` bleibt Notzugang; Passkeys einmal neu anlegen.
      - Verworfen: alles auf dem manitu-Webhosting (nur das CRM liefe dort, ohne paperless, ONLYOFFICE, Pocket ID).
      - Vor dem Bau: Konten NetBird und deSEC, DNS-Verwaltung bei manitu prüfen, Geräte (Laptop, iPhone) festlegen.
    - Externes Sicherungsziel: siehe Punkt 1 (Stand 14.12.2026).
    - Postfach: eigener IMAP-Server als dienstliche Adresse und Absender (Entscheidung 14.12.2026; Nutzer richtet es
      unter Persönliche E-Mail-Konten ein, primäre Adresse im Profil). Gmail noch aktiv – Nutzer entscheidet, ob es
      raus soll. Outlook.com/iCloud/OAuth entfallen. Danach: Zuordnung und Cockpit mit einer Test-Mail prüfen.
    - Fax und eBO: noch kein Anbieter.
    - Zwei-Faktor für das paperless-Konto `admin` (Schritt des Nutzers).
    - ONLYOFFICE-Thema im eigenen Browser einmal wählen (siehe 1.69.0).
    - Wissensgraph: inhaltliche Auswertung geänderter Dokumente braucht Hilfsagenten (Kosten) – nur auf Zuruf.
    **Offen, technisch:**
    - ~~Gelegentlicher JS-Fehler im Browserwerkzeug~~ aufgeklärt 14.12.2026: EspoCRM schreibt bei abgebrochenen
      Anfragen (Seitenwechsel) die ganze Antwort in die Konsole, bei `App/user` samt Sitzungs-Token. `browser.mjs`
      kürzt Meldungen jetzt auf 300 Zeichen und schwärzt token/password/secret/key.
    - „…“-Revision auf weitere Bereiche ausdehnen, sobald dort eigene Aktionen dazukommen (Muster s. oberflaeche.md).
40. **Mac-App, Machbarkeit** (M, ADR 0022) – Stand 14.12.2026: SwiftUI-App in `app-swiftui/` (CRM und paperless in
    einem Fenster, Serveradresse wählbar), gebaut ohne Xcode. Passkeys gehen in WKWebView nur mit Associated Domain
    (HTTPS-Domain und Developer-Konto); deshalb Anmeldung im Systemfenster (`ASWebAuthenticationSession`) mit Brücke über
    `oauth-callback.php` (Entry Point `OauthCallback`, Test `tests/app-anmeldung-test.php`). Geprüft: Bauen, Start,
    Laden von CRM und paperless (Protokoll), Weiterleitung von `oauth-callback.php` mit und ohne Kennzeichen, Testreihe.
    paperless: Passkey ging in der App nicht (Rückmeldung 14.12.2026) – gelöst mit Vorschaltdienst `paperless-zugang`
    (Caddy auf Port 8000), der den gekennzeichneten Rücksprung an die App gibt; M1-Probelauf angepasst und bestanden.
    **Offen, wartet auf den Nutzer:** Anmeldung mit Passkey in der App (CRM und paperless) und Brief in ONLYOFFICE
    bearbeiten und speichern.
37. **Wissensgraph und README** (S): nach Abschluss der Phase aktualisieren.
    **Erledigt 11.12.2026:**
    - Code-Teil des Wissensgraphen aktualisiert (`graphify update .`, 3698 Knoten, 328 Gruppen); die inhaltliche
      Auswertung der 9 geänderten Dokumente (Plan, README, ADRs …) braucht Hilfsagenten und wartet auf den Nutzer.
    - README: Versionen (Pocket ID), Kontaktnachweise statt Anrufe, Sicherung und Wiederherstellung von Pocket ID.
    - `tools/sicherung.sh` sichert Pocket ID (eigener Export) und prüft Konten, Apps und Passkeys; Wiederherstellung im
      Wegwerf-Container geprüft (Import nur bei gestopptem Dienst).

41. **Neuausrichtung für die Veröffentlichung – zum Schluss** (L, ADR 0025, Entscheidung des Nutzers 18.12.2026):
    Einzelplatz oder Büro aus einer Installation, alles in Docker (auch EspoCRM), macOS und Windows, kein NAS, eigene
    Zertifizierungsstelle im Büronetz, Sicherung als Container in einen frei wählbaren Ordner, Scanordner als einzige
    Freigabe; kein Online-Hosting. Erst wenn die App veröffentlicht werden soll – bis dahin inhaltlich weiterbauen.
    Fünf Schritte und Prüfkriterien in ADR 0025; Fernzugriff (Punkt 39) setzt danach auf denselben festen Namen auf.

## 3. Architektur-Review (codebase-design, Wissensgraph)

### 3.1 Fristen: gute Naht, falscher Ort für die Regeln
- Aufgaben entstehen an fünf Stellen: Formel *Betreuter* (Erstfristen, Überprüfung), Formel *Task* (Folgefristen),
  `Posteingang\Service::assign`, `Fristen\WebhookService` (Widerspruchsfrist), Job `VerguetungFristen`.
- Jede Aufgabe läuft durch die Task-Hooks `VorgangZuordnen` und `PersonSetzen` – Zuordnung zu Vorgang und Person ist
  damit **an einer Naht gelöst**; das bleibt so.
- Die Berichtsregeln stehen aber in EspoCRM-Formeln: ohne Tests, ohne Monatsende-Kappung (31.01. + 1 Monat = 03.03.),
  und jede Änderung von „Überprüfung spätestens bis“ legt eine **weitere** Aufgabe an, ohne die alte zu verschieben
  (aus dem Code; in den Daten noch nicht aufgetreten). Ein erneutes Erledigen eines Jahresberichts erzeugt eine zweite
  Folgefrist. → Punkt 15.

### 3.2 Posteingang-Dienst: flach, vier Zwecke hinter einer Schnittstelle
`Posteingang\Service` (966 Zeilen, 12 öffentliche Methoden) bedient zehn Aufrufer mit vier Zwecken:
Posteingang (Liste, Dokument, Zuordnen, Vorgangsvorschlag) · Schriftstücke an Person/Vorgang inkl. Zugriffsprüfung
(auch von Archiv und PDF-Vorschau genutzt) · paperless-Stammdaten (Optionen, Korrespondent anlegen, Tags abgleichen,
Feld-ID für den Webhook). Schnitt nach Zweck in drei Module gibt jedem eine kleine Schnittstelle; die Zugriffsprüfung
wird zur gemeinsamen Grundlage. → Punkt 16.

### 3.3 Testbarkeit
- Rein rechnende Module (FristRechner, VerguetungsRechner, DocxMerge, DokumentDatum) sind getestet.
- Hooks und Dienste mit Datenbank sind ungetestet. Abhängigkeit „lokal ersetzbar“: Tests gegen die echte Datenbank in
  einer zurückgerollten Transaktion, paperless darin abgeschaltet (Testgerüst in Punkt 15). paperless selbst ist eine
  fremde Abhängigkeit: erst bei Tests des Posteingangs ein Test-Adapter für `Paperless\Client`.
- Kleine, tiefe Module, die bereits gut sitzen: `Adressbuch\Anschrift`, `Brief\BriefService`, `Auswahl\Auswahlwerte`.

## 4. Nicht vorgesehen

Außerhalb dieses Systems (Einschätzung: [`anforderungskatalog-bewertung.md`](anforderungskatalog-bewertung.md)):
beBPo/EGVP/XJustiz (zugelassene Software; Pflicht beim Berufsverband klären), Fax, direkte Scanner-Ansteuerung
(Scan in den Eingangsordner), Zwei-Wege-Abgleich mit Exchange/Outlook und Desktop-Word, Module der Betreuungsbehörde,
harte Mandantentrennung (eigene Installationen), Überweisungen aus der Akte (Banking-Software).


- Zeiterfassung für die Vergütung (Pauschalsystem nach VBVG braucht sie nicht).
- Eigene Buchhaltung des Büros (Rechnungen an Dritte, Steuer) – gehört in ein Buchhaltungsprogramm.
- Cloud-Betrieb ohne eigene Sicherheitsprüfung (Gesundheitsdaten).
