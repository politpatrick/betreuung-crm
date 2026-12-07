# Entwicklungsplan Betreuung-CRM (Stand 1.8.8, Dezember 2026)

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
   **Erledigt in 1.9.6.** Aufbewahrungsfrist folgt mit dem Löschkonzept (14b).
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
11a. **Kassenbuch** (M): Barkasse/Taschengeld je Person mit Buchungen, Bestand und Quittung als PDF; fließt in die
    Rechnungslegung. Nur wenn Barkassen geführt werden (bei Heimbewohnern oft das Heim).

### Phase 5 – Kommunikation

12. **E-Mail in der Akte** (M; fasst die bisherigen Punkte 12 und 13a zusammen):
    - **Abruf:** Postfächer in EspoCRM (Büro, Mitarbeitende); Zuordnung eingehender Mails über die Absenderadresse zu
      Person bzw. Institution/Kontakt, Vorgang vorgeschlagen wie im Posteingang.
    - **Versand** aus der Akte mit Dokumenten als Anhang.
    - **Archivierung:** ein- und ausgehende Mails samt Anhängen als Dokument (EML bzw. PDF) in paperless, mit Person,
      Absender, Empfänger, Vorgang; dafür Tika/Gotenberg (13d).
    - Gescannte Anhänge alternativ über eine paperless-Mailregel in den Posteingang.
    *Prüfkriterium:* Eine Mail vom Jobcenter landet mit Anhang als Dokument bei der richtigen Person und im Vorgang.
13. **Termine und Hausbesuche** (S, Bordmittel): EspoCRM-Kalender und Termine mit Ort, mobil im Browser; nur Tagesliste
    prüfen. Fällt mit Punkt 4 zusammen.
13b. **Kalender-Abo** (S–M): ICS-Link je Benutzer (nur lesen) für Handy/Outlook; Zwei-Wege-Abgleich bleibt außerhalb.
13c. **Serienbrief** (M): eine Vorlage an viele Empfänger bzw. für viele Personen (z. B. Rundschreiben, Jahresanfragen).
13d. **Office-Formate im Archiv** (S, Einstellen): paperless mit **Tika** und **Gotenberg** (Docker) für DOCX/XLSX/E-Mail –
    Voraussetzung für Punkt 12.
14. **Elektronischer Rechtsverkehr** (prüfen): ob und wie Schreiben an Gerichte elektronisch eingereicht werden (beBPo)
    und ob eine Übergabe aus der Akte sinnvoll ist – erst Bedarf klären, nicht bauen.

### Phase 5b – Auswertung und Datenschutz

14a. **Auswertungen** (M oder extern): Fallbelastung je Mitarbeitende:r, Fristeneinhaltung, Vergütungen, mittellos/
    nicht mittellos – als Dashlets oder mit **Metabase** (Open Source, nur Lesezugriff auf die Datenbank).
14b. **Löschkonzept** (M): Aufbewahrungsende je Akte, Job mit Freigabe, der abgelaufene Akten samt paperless-Dokumenten
    löscht; Fristen rechtlich klären.
14c. **Änderungsprotokoll** (S, Einstellen): weitere Felder auf „protokolliert“ (Gesundheitsdaten, Vermögen, Rollen).
14d. **Vertretung** (S): befristete Teamzugehörigkeit für Urlaub/Krankheit.

### Phase 6 – Technik (begleitend, jeweils vor dem Umbau eines Bereichs)

15. **Berichtsfristen in PHP + Testgerüst** (M) – **vor Phase 2/3**, weil Kontaktwarnung, Genehmigungen, Betreuungsende
    und Stammbehörde neue Fristen anlegen. Detailplan: [`2026-12-02-berichtsfristen-in-php.md`](2026-12-02-berichtsfristen-in-php.md).
    **Erledigt in 1.9.0** (ADR 0009).
16. **Posteingang aufteilen** (M): `Posteingang\Service` nach Zweck schneiden (siehe 3.2), `posteingang.js` in Teilansichten.
17. **Kompatibilität EspoCRM 10** (S): installiert ist 10.1.4, das README nennt „getestet mit 9.3.11“ – Abgleich und
    README nachziehen. **Erledigt 2026-12-02:** Fehlerprotokoll der 10.1.4 frei von Meldungen der Erweiterung, README angepasst.
18. **Migrationen ordnen** (S–M): `AfterInstall.php` in benannte, wiederholbare Migrationsklassen.
19. **Weitere Tests über das Testgerüst** (M): Gericht-Abgleich, Aufgaben-Zuordnung, Anschrift, Vergütungsentwürfe.
20. **Wissensgraph** (S): nach jeder Phase `/graphify . --update`.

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
