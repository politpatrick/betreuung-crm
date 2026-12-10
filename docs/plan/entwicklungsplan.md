# Entwicklungsplan Betreuung-CRM (Stand 1.10.1, Dezember 2026)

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
2. **Zugang absichern** (S, nur Einstellungen): 2-Faktor-Anmeldung (TOTP, in EspoCRM eingebaut) für alle, strenger ACL-Modus, Rollen um
   die übrigen Bereiche ergänzt; paperless-Konten mit Besitzerrechten oder nur für Vollzugriff.
   *Prüfkriterium:* Rolle „Nur lesen“ sieht keine fremden Teams, Anmeldung ohne zweiten Faktor scheitert.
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
