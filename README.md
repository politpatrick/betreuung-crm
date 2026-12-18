<img src="assets/logo/betreuung-logo.png" alt="Betreuung – Akte · Fristen · Vergütung" width="400">

# Betreuung – EspoCRM-Erweiterung

Akten und Fristen für die rechtliche Betreuung, für Büros mit mehreren Mitarbeitenden.

Im Einsatz und getestet mit EspoCRM 10.1.4 (installierbar ab 9.0), paperless-ngx 3.5.1, ONLYOFFICE Docs 10.0.0 und
Pocket ID 3.0.0.

## Installieren

Noch kein EspoCRM? Testinstallation auf dem Mac (Homebrew, ohne Docker):
`bash tools/install-espocrm-macos.sh`, danach den Web-Installer unter http://localhost:8090 durchlaufen.

1. Datenbank sichern: `mariadb-dump espocrm > espocrm-backup.sql`
2. In EspoCRM: **Administration → Erweiterungen → Hochladen**, dann `dist/betreuung-1.78.2.zip` auswählen und auf **Installieren** klicken.
   Alternativ über die Kommandozeile im EspoCRM-Ordner:
   `php command.php extension --file=/pfad/zu/betreuung-1.78.2.zip`
3. Den Browser mit Cmd+Shift+R neu laden.
4. Für ausfüllbare PDF-Formulare: **qpdf** installieren (`brew install qpdf` bzw. `apt install qpdf`). Liegt es nicht
   an einem üblichen Ort, den Pfad in `data/config.php` als `'betreuungQpdf' => '/pfad/zu/qpdf'` eintragen.

**Wer vorher `espocrm-betreuung.php` benutzt hat:** Dieses Skript legt die Entität `CBetreuter` mit `c`-Feldern
(`cVorgangsart`, `cFristart`, `cRolle`, `cInstitutionsart`) an, die Erweiterung dagegen `Betreuter`. Die Reste des
Skripts liegen unter `custom/Espo/Custom` und **haben Vorrang vor der Erweiterung**. Typische Folgen:
am Vorgang fehlt das Feld *Betreute Person* (dann lässt sich kein Vorgang speichern), statt der Felder der
Erweiterung erscheinen die alten, nach erledigtem Jahresbericht entsteht keine Folgefrist, und bei Aufgaben,
Terminen, Anrufen und E-Mails fehlt die betreute Person unter *Bezieht sich auf*.

**Nicht `php espocrm-betreuung.php --entfernen` benutzen.** Das Skript löscht Rollen und Team nach Namen, also auch
die gleichnamigen der Erweiterung. Außerdem setzt es die Navigation zurück und leert die Aufgaben-Formel. Die
Layouts des Skripts entfernt es nicht.

Stattdessen von Hand im EspoCRM-Ordner aufräumen:

1. Sichern: `mariadb-dump espocrm > vor-bereinigung.sql` und `tar -czf custom-vor-bereinigung.tgz custom/Espo/Custom`
2. Unter `custom/Espo/Custom/` löschen:
   - alles mit `CBetreuter` im Namen: `Controllers/CBetreuter.php`, `Resources/metadata/*/CBetreuter.json`,
     `Resources/i18n/*/CBetreuter.json`, `Resources/layouts/CBetreuter/`
   - die Layouts `Resources/layouts/{Case,Account,Contact,Task}/` (sie enthalten die `c`-Felder)
   - `Resources/metadata/formula/Task.json` (alte Formel mit `cFristart`)
   - in `Resources/metadata/entityDefs/{Case,Account,Contact,Task,Document,Call,Meeting,Email}.json`,
     `Resources/metadata/clientDefs/*.json` und `Resources/i18n/{de_DE,en_US}/*.json` alle Einträge, die mit `c` +
     Großbuchstaben beginnen (`cVorgangsart`, `cBetreute` …) oder auf `CBetreuter` verweisen, dazu
     `fields.parent` in Task, Call, Meeting und Email. Leere Dateien ganz löschen. **Behalten:**
     `fields.vorgangsart` bzw. `fields.fristart` in `Case.json`/`Task.json`, falls du über **+** eigene Werte ergänzt hast.
3. In der Datenbank:
   ```sql
   DELETE FROM note WHERE parent_type = 'CBetreuter' OR related_type = 'CBetreuter';
   DROP TABLE c_betreuter_dokument, c_betreuter_institution, c_betreuter_kontakt, c_betreuter;
   ALTER TABLE `case` DROP COLUMN c_vorgangsart, DROP COLUMN c_betreuter_id;
   ALTER TABLE account DROP COLUMN c_institutionsart;
   ALTER TABLE contact DROP COLUMN c_rolle;
   ALTER TABLE task DROP COLUMN c_fristart;
   ```
   Vorher prüfen, ob in `c_betreuter` oder den `c_`-Spalten noch Daten stehen, die du übernehmen willst.
4. `php command.php rebuild` und den Browser mit Cmd+Shift+R neu laden.

Rollen, Team und die Bezeichnungen „Institution“ und „Vorgang“ bleiben dabei bestehen. Die Erweiterung nutzt sie weiter.

## Inhalt

| Bereich | Was |
|---|---|
| **Betreute Personen** (neu) | Geburtsdatum, Aktenzeichen, Status, Bestellt am, Überprüfung spätestens bis, Aufgabenkreise (alle Aufgabenbereiche nach § 1815 BGB, auch Unterbringung, freiheitsentziehende Maßnahmen, Umgang, Aufenthalt im Ausland, Kontrollbetreuung), Einwilligungsvorbehalt (+ Umfang), Wohnform, Vergütung; Staatsangehörigkeit und weitere, Ausweis mit Nummer und ausstellender Behörde, Steuernummer und Steuererklärung (Themenkarte „Behörden und Rechtliches“) |
| Verknüpfungen | Betreuungsgericht, Institutionen, Personen, Vorgänge, Dokumente; Aufgaben, Kontakte und E-Mails können der Person zugeordnet werden |
| Institution (= Firma) | Feld *Art der Institution* (Gericht, Jobcenter, Krankenkasse …) |
| Kontakt | Feld *Rolle* (Angehörige/r, Arzt/Ärztin, Sachbearbeiter/in …) |
| Vorgang | Ein **Thema der Akte** (Aktenregister), z. B. „AOK – Pflegegrad“ oder „Haftpflichtversicherung“. Feld *Vorgangsart* als Thema (Gesundheitssorge, Versicherungen, Wohnen …). Status *Offen*, *Ruhend*, *Abgeschlossen*. Was abzuarbeiten ist – Antrag, Widerspruch, Klage, Genehmigung, Schriftverkehr, Berichte – ist eine **Aufgabe** im Vorgang. Panel *Schriftstücke* mit allen zugeordneten paperless-Dokumenten. Jeder Vorgang gehört zu einer betreuten Person (Pflichtfeld *Betreute Person*; ältere Vorgänge ohne Person verlangen es beim nächsten Speichern) und erscheint dort in der Liste *Vorgänge*, offene wie abgeschlossene |
| Aufgabe | Feld *Aufgabenart* (Antrag, Widerspruch, Klage, Genehmigung Betreuungsgericht, Schriftverkehr, Berichte, Fristen …); das Fälligkeitsdatum ist die Frist. Aufgaben hängen, wenn möglich, an einem Vorgang: Berichtspflichten und Vergütungsanträge immer an „Rechtliche Betreuung“ (auch die automatischen und Folgefristen; wird der Vorgang später angelegt, ziehen offene Berichtsaufgaben um), Widerspruchsfristen aus eingelesenen Bescheiden an den Vorgang, den der Posteingang für diesen Absender vorschlägt, Aufgaben aus dem Posteingang an den gewählten Vorgang. Jede Aufgabe trägt automatisch das Feld *Betreute Person* (aus Vorgang oder Person): Spalte und Filter in der Aufgabenliste; das Aufgaben-Panel an der Person zeigt auch die Aufgaben ihrer Vorgänge; wechselt ein Vorgang die Person, wechseln seine Aufgaben mit. Das Aufgaben-Panel sortiert nach Fälligkeit (früheste zuerst, ohne Datum am Ende). In jedem Auswahlfeld steht hinter dem Namen grau etwas Unterscheidendes: beim Vorgang die betreute Person, bei der Person Aktenzeichen bzw. Geburtsdatum, beim Kontakt Institution bzw. Ort, bei der Institution der Ort (Auswahlfenster mit entsprechenden Spalten, im Posteingang bei gleichen Absendernamen der Ort); die Schnellsuche der Vorgänge sucht Wort für Wort in Name, Beschreibung, Nummer und Vor-/Nachname der Person („Max Mustermann“, „Mustermann Bürgergeld“) |
| Rollen | *Betreuer/in* (eigenes Team), *Büro/Verwaltung* (alles), *Nur lesen (Vertretung/Praktikum)* |
| Team | *Vertretungsgruppe A* als Beispiel |
| **Dokumente** (neu in 1.7) | Jedes Dokument gehört zu einer betreuten Person und hat Absender, Empfänger, Richtung (Eingang/Ausgang), optional Vorgang. Scans werden beim Zuordnen im Posteingang zu Dokumenten, Briefe lassen sich mit **In paperless ablegen** archivieren. Institutionen und Kontakte sind zugleich die Korrespondenten in paperless (siehe unten) |
| **Briefe und ONLYOFFICE** (neu in 1.6) | *Neues Dokument* an Person und Vorgang, leer oder aus Word-Vorlagen mit Platzhaltern, Bearbeiten von Word-, Excel- und PowerPoint-Dateien im Browser mit ONLYOFFICE Docs (Community Edition, kostenlos) |
| **Vergütung** (neu in 1.6) | Vorgang *Rechtliche Betreuung* je Person, Abrechnungsvorlagen nach VBVG 2026 (Stufe 1 und 2, Verein) und § 1878 BGB, Vergütungsabrechnung je Quartal mit PDF-Antrag, Aufgaben vor dem Erlöschen (siehe unten) |
| **Offene Aufgaben** (neu in 1.4) | Panel an der betreuten Person: alle offenen Aufgaben der Person **und ihrer Vorgänge**, nach Fälligkeit, Überfälliges rot |
| **Fristen beim Einlesen** (neu in 1.3) | Bescheide mit Rechtsbehelfsbelehrung erzeugen sofort eine Widerspruchsfrist als Aufgabe (paperless-Webhook) |
| **Dokumente an Person und Vorgang** | Reiter *Dokumente*: Liste wie die Seite Dokumente mit Filterzeile, Volltextsuche in den eigenen Dokumenten, Hinweis auf Schriftstücke nur in paperless, E-Mails per Drag-and-Drop (früher Panel *Schriftstücke*) |
| **Posteingang** (neu in 1.1) | Scans aus paperless-ngx nacheinander einer Person zuordnen, mit Vorgang und Frist (siehe unten) |
| Navigation | Auf Betreuung zugeschnitten. Wird nur bei der Erstinstallation gesetzt. Steht die Zeitzone dabei noch auf UTC, wird Europe/Berlin eingestellt, und der Wochenbeginn wird Montag. |

### Verzeichnis

Der Menüpunkt **Verzeichnis** fasst die Listen von Vorgängen, Aufgaben, Kontakten, Dokumenten, Institutionen und
Personen zusammen: oben die Reiter, darunter Suchfelder, Knöpfe (z. B. „Vorgang anlegen“, „Datei hochladen“) und die
Liste. Der zuletzt gewählte Reiter bleibt erhalten. Links auf eine dieser Listen (Brotkrumen, Startseite) führen dorthin.

Das **Suchfeld** über einer Liste sucht in allen Spalten: Namen, Personen, Institutionen, Absender und Empfänger, Status
und Arten (über die Bezeichnung, z. B. „ruhend“), Datum als `24.11.2026`, `11.2026` oder `2026`. Mehrere Wörter grenzen
ein – jedes muss irgendwo vorkommen („Jobcenter Eingang“).

**Spalten | Volltext:** Der Umschalter unter dem Suchfeld wechselt zur **Volltextsuche**. Sie sucht in allen Texten des
Eintrags (Name, Beschreibung, Ergebnis, Eindruck …) und in seinem Verlauf, bei Dokumenten im erkannten Text aus
paperless – auch in Wortteilen („Pflegekass“ findet „Pflegekasse“); jedes Wort muss vorkommen. Das Ergebnis ist dieselbe
Liste, nur mit den Treffern und zusammen mit den übrigen Filtern; unter jedem Treffer steht die Fundstelle mit dem
markierten Wort. Namen verknüpfter Einträge (die Institution am Vorgang) findet die Suche über die Spalten. Die Wahl
gilt für alle Reiter. Du siehst nur Treffer, die du lesen darfst.

Detailseiten haben neben **Bearbeiten** den Knopf **‹ Zurück**, wenn du von einer anderen Detailseite kommst.

### Listen sortieren und filtern

In jeder Liste (Dokumente, Institutionen, Kontakte, Aufgaben, Vorgänge, betreute Personen …) sortiert ein Klick auf den
Spaltenkopf. Darunter steht eine **Filterzeile**: Text und Namen in Teilen eintippen („erika“, „Kasse“), Datum in Teilen
(`2026`, `12.2026`, `10.12.2026`, auch `> 1.10.2026`), Zahlen mit Vergleich (`> 100`), Auswahllisten und Ja/Nein über
die Auswahl. Mehrere Spaltenfilter wirken zusammen und zusätzlich zur normalen Suche.

**Volltextsuche:** Im **Verzeichnis** unter *Dokumente* mit dem Umschalter **Volltext** (siehe Verzeichnis), am Reiter
*Dokumente* von Person und Vorgang mit dem eigenen Suchfeld: Sie sucht im erkannten Text aus paperless – auch in
Wortteilen („Zuzahlung“ findet „Zuzahlungsbefreiung“); mehrere Wörter müssen alle vorkommen, eine genaue Wortgruppe
steht in Anführungszeichen. Die Liste zeigt dann nur die passenden Dokumente; du siehst nur Dokumente der Akten, die du
lesen darfst.

### Fristen-Cockpit

Die Startseite zeigt sechs flache Panels – je zwei nebeneinander, ohne Scrollen auf einer Seite:

| Panel | Inhalt |
|---|---|
| **Überfällig** | offene Aufgaben mit abgelaufener Frist |
| **Nächste 14 Tage** | was demnächst fällig wird |
| **Termine (7 Tage)** | geplante Termine von heute bis in einer Woche, mit Uhrzeit, Person und Ort |
| **Berichte** | je aktiver Person die nächste Frist für Vermögensverzeichnis, Anfangs-, Jahresbericht oder Rechnungslegung – rot, wenn überfällig oder wenn gar keine Berichtsfrist angelegt ist |
| **Ohne Kontakt** | kein persönlicher Kontakt seit der Warnfrist (Vorgabe 3 Monate) |
| **E-Mails ungelesen** | die neuesten ungelesenen Mails im eigenen Posteingang, dazu „… ohne Akte zuordnen“ |

Jedes Panel zeigt so viele Einträge, wie hineinpassen, die Anzahl steht im Kopf, der Rest über „alle N“. Den Umfang
(**Meine**, **Team**, **Alle**) stellst du je Panel über dessen Menü (…) ein; es erscheint nur, was du sehen darfst.
Panels lassen sich wie jedes Dashlet verschieben, entfernen oder über das Menü des Dashboards neu hinzufügen.

### Farbschema

Jeder Bereich hat eine feste Farbe aus Apples Systemfarben – in der Seitenleiste, in Kopfzeilen, Panels und an den
Symbolen der Beteiligten: Posteingang rot, Aufgaben orange, Institutionen gelb, Termine/Kalender/Kontakte
grün, Unterwegs mint, Kontakte hellblau, Finanzen cyan, betreute Personen blau, Vorgänge und Genehmigungen indigo,
E-Mails lila, Vorlagen pink, Dokumente braun, Organisation grau.

### Fristen-Automatik

- **Erstes Eintragen von „Bestellt am“:** Es entstehen vier Aufgaben: Vermögensverzeichnis (+1 Monat), Anfangsbericht (+3 Monate), Jahresbericht (+12 Monate) und Rechnungslegung (+12 Monate). Monatsenden werden gekappt: Bestellung am 31.01. ergibt den 28./29.02.
- **„Überprüfung spätestens bis“:** Es gibt genau eine offene Aufgabe drei Monate vor diesem Datum. Ändert sich das Datum, wird sie verschoben.
- **Jahresbericht oder Rechnungslegung erledigt:** Die Aufgabe fürs Folgejahr entsteht einmal, am selben Vorgang bzw. an der Person – auch wenn die Aufgabe wieder geöffnet und erneut erledigt wird.

- **„Einwilligungsvorbehalt überprüfen bis“ / „Vorläufige Bestellung bis“:** je eine offene Aufgabe drei Monate bzw. einen Monat vorher (Aufgabenarten *Überprüfung Einwilligungsvorbehalt*, *Ende vorläufige Bestellung*).
- **Genehmigungen** (Unterbringung, freiheitsentziehende und ärztliche Maßnahmen, Wohnungsaufgabe, Grundstücks- und Erbschaftsgeschäfte) erfasst du an der Person bzw. am Vorgang im Panel *Genehmigungen*: Art, beantragt/erteilt am, **Gültig bis**, einstweilige Anordnung, Aktenzeichen. Ist sie erteilt, entsteht die Aufgabe *Verlängerung prüfen* sechs Wochen vor Ablauf (bei einstweiliger Anordnung eine Woche); sie wandert mit, wenn sich „Gültig bis“ ändert. „Beendet“ oder „Abgelehnt“ bricht sie ab – endet eine Unterbringung vorzeitig, das Gericht unterrichten (§ 1831 Abs. 3 BGB).
- **„bis“-Felder der Themenkarten:** Rundfunkbeitrag befreit bis (8 Wochen vorher), Ausweis gültig bis (12),
  Schwerbehindertenausweis gültig bis (12), Gesamtplan/Bewilligung bis (12), Zuzahlungsbefreiung befreit bis (8),
  Bewährung/Aufsicht bis (4 Wochen): je eine offene Aufgabe der Art *Ablauf/Verlängerung*, sichtbar in der Karte und im
  Themen-Vorgang der Zeile (sonst an der Person). Neues Datum verschiebt sie, Datum löschen bricht sie ab. Felder und
  Vorlauf stehen in `metadata/app/betreuungAblauffristen.json`.

Die Zeiträume sind Vorschläge. Maßgeblich ist, was das Gericht festlegt; die einzelne Aufgabe lässt sich jederzeit
umdatieren. Die Standardzeiträume stehen in `Tools/Fristen/Berichtsfristen.php` (bis 1.8 als Formel im Entity Manager).

### Reiter an der betreuten Person

Über der Seite der betreuten Person stehen Reiter, die die ganze Seite umschalten – Felder und Panels beider Spalten:

| Reiter | Inhalt |
|---|---|
| **Allgemein** | Person (auch Geburtsname/-ort, Kinder, tatsächlicher Aufenthalt, Versicherungs- und Steuernummern), Betreuung, Betreuungsverfahren (Richter/in, Rechtspfleger/in, Verfahrenspfleger/in, Gutachten, Betreuerausweis), Notizen; rechts Zuständig, **Institutionen** und **Personen** |
| **Vorgänge & Aufgaben** | Offene Aufgaben, Vorgänge, Genehmigungen, Aufgaben, Termine, Verlauf, Ereignisse |
| **Person & Wünsche** | Verständigung und Absprachen (Leichte Sprache, Dolmetschen …, Erreichbarkeit, Kontakthäufigkeit), Sicht der Person (§ 1821 Abs. 2 BGB, acht Fragen aus dem Erstgespräch), Biografie |
| **Gesundheit & Vorsorge** | Pflegegrad, GdB, Diagnosen, Medikamente, Allergien, Hilfsmittel; Vorsorgevollmacht, Patientenverfügung, Testament, Bestattungswünsche, Organspende, Online-Konten (ohne Passwörter), Post |
| **Wohnen** | Wohnform, Schlüssel/Hausnotruf, zu versorgende Kinder, Angehörige, Haustiere |
| **Finanzen** | Schuldnerberatung, Zahlungen, Vermögen, Vergütungsabrechnungen |
| **Rechtliches** | Behörden und Rechtliches: Ausweisdokument, Verfahren, PKH, Strafverfahren, Bewährung, Verteidigung |
| **Dokumente** | Dokumente (Liste mit Volltextsuche, die die Liste eingrenzt, und Mail-Ablage) |

Beim **Bearbeiten** bleiben die Reiter nutzbar und schalten die Felder um (Reiter ohne Felder sind dann gesperrt);
fehlt beim Speichern ein Pflichtfeld in einem anderen Reiter, wird dieser rot markiert und geöffnet. Der zuletzt
gewählte Reiter bleibt beim Zurückkehren erhalten. In **Panels anordnen** legst du je Panel selbst fest, in welchem Reiter
es steht; Feldbereiche, die du im Layout-Manager hinzufügst, erscheinen unter *Allgemein*.

**Stammblatt-Merkmale:** In den Reitern *Person & Wünsche* (Biografie, Soziales Netz), *Gesundheit & Vorsorge*
(Gesundheit, Vorsorge), *Wohnen* und *Rechtliches* (Behörden und Rechtliches) steht je Bereich die Tabelle aus dem
Stammblatt (die Nummern B2–B11 des Formulars nur noch in der Word-Vorlage): alle Merkmale des
Formulars mit Ist-Stand, Ressourcen/Selbstständigkeit, Wunsch der Person, Zielen (in einer Spalte untereinander,
nur die ausgefüllten Abschnitte), in einer eigenen Spalte die Beteiligten, Vorgänge und Aufgaben der Zeile, dazu Quelle
(P Person, D Dokument,
Dr Dritte, B eigene Beobachtung) und Status (✓ bestätigt, ? offen, – nicht erforderlich). Klick auf eine Zeile erfasst
bzw. öffnet sie, „+“ im Panelkopf legt ein eigenes Merkmal an. Der Katalog steht in
`metadata/app/betreuungStammblatt.json` und lässt sich dort erweitern. Die Briefvorlage **Stammblatt** erzeugt Basisdaten,
Betreuungsverfahren und alle Bereiche aus der Akte. Platzhalter: eine Tabellenzeile mit `{{merkmale.wohnen.merkmal}}`,
`{{merkmale.wohnen.istStand}}`, `…ressourcen`, `…wunsch`, `…ziel`, `…quelleStatus` wird je Merkmal wiederholt (Bereiche
`biografie`, `sozial`, `gesundheit`, `wohnen`, `behoerden`, `vorsorge`); `{{merkmale.wohnen.text}}` fasst die erfassten
Zeilen als Stichpunkte zusammen, z. B. für Berichte.

**Themenkarten:** In allen Stammblatt-Bereichen (Person & Wünsche, Gesundheit & Vorsorge, Wohnen, Beteiligte) ist jede
Stammblatt-Zeile eine Karte, und jede Angabe steht nur einmal. Wohnen: Wohnform und seit wann, Vertrag und Rückstände,
Zustand und Barrieren, Haushalt und Hilfen, Rundfunkbeitrag (befreit bis), Strom/Gas, Kaution und Vertragsunterlagen,
Meldeadresse, Hausnotruf, Schlüssel, Inventar. Person & Wünsche: Biografie, Schul- und Berufsabschluss, Interessen,
Religion und Ernährung, Kontakt zu Angehörigen, soziale Einbindung, belastende Kontakte und Schutz, Tätigkeit (Arbeit,
WfbM, Rente …), Mobilität und Führerschein, Kinder. Beteiligte/Behörden: Ausweisdokument (gültig bis), laufende
Verfahren und PKH, Strafverfahren mit Bewährung und Auflagen, Verteidigung. In Gesundheit & Vorsorge: oben die Felder zum Thema – meist Auswahllisten: Versicherungsart, Zuzahlungsbefreiung (mit „befreit bis“),
Pflegegrad seit und Leistungen der Pflegekasse, GdB/Merkzeichen mit Ausweis-Ablauf, Leistungen der Eingliederungshilfe und
Gesamtplan bis, Therapien, Suchtmittel und Krisenplan, Einwilligungsfähigkeit, vorhandene Unterlagen, Zusatzversicherungen
und Reha, Hilfebedarf im Alltag; Vorsorgevollmacht (erteilt am, Umfang, Aufbewahrung), Patientenverfügung, Testament und
Bestattung (Art, Vorsorge), Konten und Geräte, Postweg. Bei Therapien, EGH-Leistungen, Suchtmitteln, Zusatzversicherungen, Hilfebedarf und Konten kannst du auch eigene Einträge tippen.
Zum Ändern mit der Maus darüberfahren und den Stift anklicken; der Reiter bleibt auch unter „Bearbeiten“ offen – darunter die Listen **Diagnosen**,
**Medikamente**, **Allergien/Unverträglichkeiten** und **Hilfsmittel** („+“ legt einen Eintrag an, Klick öffnet ihn), dann
die Einschätzung (Ist-Stand, Ressourcen, Wunsch, Ziel); rechts Beteiligte, Vorgang und Aufgaben. Diagnosen suchst du im
**ICD-10-GM 2026**: ein paar Buchstaben oder den Kode tippen, Treffer wählen – Kode und amtliche Bezeichnung werden
eingetragen, eine freie Bezeichnung geht auch. „notfallrelevant“ bringt die Diagnose ins Notfallblatt. Allergien und
Hilfsmittel schlagen eine Grundliste und im Büro schon benutzte Bezeichnungen vor; Aufbewahrungsorte sind ergänzbare
Auswahllisten. Abgesetzte Medikamente bekommen ein „bis“ und verschwinden aus den aktuellen Angaben. Platzhalter wie
bisher: `{{betreuter.diagnosen}}`, `{{betreuter.notfallDiagnosen}}`, `{{betreuter.medikamente}}`, `{{betreuter.allergien}}`,
`{{betreuter.hilfsmittel}}` (eine Zeile je Eintrag), als Tabelle `{{angaben.diagnose.code}}`, `{{angaben.diagnose.name}}`
usw. (`angaben.medikament`, `…allergie`, `…hilfsmittel`). Früher als Freitext erfasste Diagnosen, Medikamente usw.
wurden bei der Installation als Einträge übernommen.

**Ziele und Maßnahmen:** In jeder Themenkarte steht die Liste **Ziele** („+“ legt eines an, Klick öffnet es), alle
Ziele der Person zusätzlich im Panel **Ziele** unter *Person & Wünsche*. Ein Ziel hat den Wunsch der Person dazu, „bis
wann“, einen **Stand** (offen, in Arbeit, erreicht, teilweise erreicht, nicht erreicht, aufgegeben – das Datum setzt
sich selbst) und eine Begründung. **Maßnahmen** sind Aufgaben: In der Aufgabe wählst du das **Ziel** und die
**Unterstützungsform** (Beratung, unterstützte Entscheidung, gemeinsames Handeln, stellvertretend mit/ohne
Rücksprache). Die Berichte füllen daraus unter 5. vor: Wünsche laut Akte (`{{ziele.wuensche}}`), Ziele
(`{{ziele.offen}}`), Umsetzung der bisherigen Ziele (`{{ziele.umsetzung}}`) und Maßnahmen je Ziel mit
Unterstützungsform (`{{ziele.massnahmen}}`); als Tabelle `{{ziele.name}}`, `{{ziele.stand}}`, `{{ziele.begruendung}}` …
Früher als Text erfasste „Ziel/Maßnahme“ wurde als Ziel übernommen.

**Verlauf und Quellen:** Jede Stammblatt-Zeile zeigt den heutigen Stand mit „seit …“. Ändert sich etwas (Pflegegrad
2 → 3, Umzug), nimm **„Neuer Stand“**: Die Angaben werden übernommen, du änderst sie, und der bisherige Stand endet am
Vortag; **„Verlauf (n)“** klappt die früheren Stände mit Zeitraum auf. Einfaches Bearbeiten bleibt für Korrekturen.
Als **Nachweise** hängst du Dokumente an die Zeile (Feld „Nachweise“, Büroklammer im Panel). Auch Rollen in der Akte
haben *seit/bis* (z. B. Arztwechsel: beim alten Arzt „bis“ setzen) und Nachweise (Vollmacht, Mietvertrag);
beendete Rollen erscheinen nicht mehr in Notfallübersicht und Platzhaltern. Vorlagen
zeigen Merkmale und Rollen zum **Stichtag** des Briefdialogs. Wichtige Einzelfelder (Pflegegrad, GdB, Merkzeichen,
Wohnform, Familienstand, Aufgabenkreise, Einwilligungsvorbehalt, Vorsorge …) erscheinen bei Änderungen mit Datum im
Panel „Ereignisse“. Platzhalter je Zeile zusätzlich `{{merkmale.<bereich>.seit}}`, `{{merkmale.<bereich>.nachweise}}`.

**Vorlagen an einem Ort:** Der Menüpunkt **Vorlagen** sammelt alles mit Reitern – *Standardvorgänge*, *Aufgabenvorlagen*,
*Briefvorlagen* (auch Berichte, Stammblatt, Notfallübersicht, Verzeichnisse), *Abrechnungsvorlagen* und *Eigene Felder* –,
je Reiter die gewohnte Liste mit Suche und „… anlegen“.

**Archiv:** Der Menüpunkt **Archiv** zeigt die Dokumente in paperless, ohne in paperless zu wechseln. Oben die Suche –
dieselbe Suchmaschine wie in paperless, mit Wortteilen, „genauer Wendung“, AND/OR/NOT, `tag:…`, `korrespondent:…` –
und Filter nach Person, Korrespondent, Dokumenttyp, Tags und Zeitraum (Administratoren auch „ohne Person“), links die
Treffer mit Fundstelle, rechts Vorschau und Angaben: Titel, Datum, Korrespondent, Dokumenttyp, Personen, Vorgang und
Tags lassen sich dort ändern; „Ähnliche Dokumente“ sucht verwandte. Die Treffer stehen als Tabelle mit 50 je Seite;
ein Klick öffnet das Dokument mit Vorschau, Angaben und **Fassungen** (frühere Fassungen ansehen und herunterladen),
↑/↓ blättert durch die Treffer, „Zurück zur Liste“ behält die Suche. Alle Links im CRM auf ein Dokument führen ins
Archiv. Über **Hochladen** kommen Dateien mit der gewählten Person ins Archiv und laufen durch den Posteingang. Im
Dokument stehen **Notizen**, der **Verlauf** (wer hat wann was geändert) und Vorschläge von paperless für Typ, Tags und
Datum. „Suche merken“ legt die aktuelle Suche als **Ansicht** ab. Zu sehen ist, was du im CRM sehen darfst.
Einrichtung (Tags verwalten, Arbeitsabläufe, E-Mail-Abruf, Papierkorb) über „Verwaltung in paperless“ (ADR 0024).

**Eigene Felder:** Unter Vorlagen → *Eigene Felder* ergänzen Administratoren Stammdatenfelder der Person (Text, langer
Text, Auswahl, Mehrfachauswahl, Datum, Ja/Nein, Zahl) und stellen sie in eine Zeile der Themenkarten. Das Feld erscheint
dann in der Themenkarte, im Gespräch, im Aktenauszug, im Vorgang, im Stammblatt (Abschnitt „Eigene Felder“) und als
Platzhalter `{{betreuter.<technischer Name>}}`. Die Art ist nach dem Anlegen fest; „Aktiv“ aus blendet das Feld aus und
behält die Einträge, Löschen geht nur ohne Einträge. **„Standardvorgang daraus bilden“** am Feld legt einen
Standardvorgang mit dem Feld als Hinweis an (ADR 0023). Die vier einzelnen Menüpunkte wurden beim Update einmalig zu diesem einen
zusammengefasst; wer sie lieber einzeln hat, stellt das unter Einstellungen → Navigation um.

**Vorgänge aus Stammdaten:** Vorgänge sind die Themen der Akte. Der Katalog **Standardvorgänge** (Navigation) deckt alle
Stammdaten ab – 37 Themen von Krankenversicherung, Pflegekasse und Medizinischer Versorgung über Bank und Konten, Schulden,
Rente, Versicherungen, Mietwohnung, Einrichtung, Energie bis Bürgergeld, Grundsicherung, Wohngeld, Kindergeld, Hilfe zur
Pflege, Aufenthaltsrecht, Unterbringung, freiheitsentziehende Maßnahmen, Verfahren, Post, Vorsorge und Kontrollbetreuung;
jeder mit zuständigen Rollen, Stammblatt-Zeilen und einer Beschreibung mit den Stammdaten des Themas. Vorgeschlagen wird
nach Bedingungen aus der Akte (Wohnform, Aufgabenbereich, Leistungsart einer Zahlung, Vermögensart, Genehmigung); im
Vorgang stehen alle Felder seiner Themenkarten. Beim Bearbeiten eines Standardvorgangs stellt „Hinweis hinzufügen“ die
Bedingungen zusammen (Feld, „ist“/„ist nicht“, Wert). **„Vorgänge aus
Stammdaten“** (Menü ▾ an der Person) zeigt, welche Vorgänge die Akte nahelegt – mit Begründung (z. B. „Beteiligte: AOK
(Krankenkasse)“, „Pflegegrad: 2“, „Zahlung: Altersrente“, „2 Vermögensposten“) –, vorhandene sind markiert; angehakt
und angelegt bekommt der Vorgang Institution und Kontakte aus den Beteiligten. Jede Stammblatt-Zeile zeigt ihren
Themen-Vorgang; fehlt er, legt „⋯ → Vorgang zum Thema anlegen“ ihn an. Bestehende Vorgänge wurden über ihren Namen dem
Standardvorgang zugeordnet (Feld „Standardvorgang“ am Vorgang, änderbar).

**Stammdaten im Vorgang:** Jeder Vorgang mit Standardvorgang hat das Panel **Stammdaten** – die Stammblatt-Zeilen seines
Themas mit heutigem Stand, „seit“, Nachweisen und Wunsch/Ziel („Neuer Stand“ bzw. „Erfassen“ direkt dort), die passenden
Felder der Person (z. B. Versichertennummer) und die Beteiligten in den zuständigen Rollen – immer aktuell.

**Merkmal erfassen:** Im Dialog und im kompletten Formular eines Stammblatt-Merkmals wählst du **Institutionen** und
**Personen** (mit „+“ auch neu; die Beteiligten in den Rollen der Zeile sind schon eingetragen, auch eine neue Rolle
in der Akte erscheint am Merkmal) – sie werden Beteiligte der Person, ohne Rolle mit der Rolle der Zeile –, den
**Vorgang** (vorbelegt mit dem Themen-Vorgang der Zeile; Auswahl auf die Vorgänge der Person beschränkt, „+“ legt einen
neuen an, der beim Speichern den Standardvorgang der Zeile bekommt) und **„Aufgaben aus Vorlage anlegen“** (passende
Vorlagen vorgefiltert): beim Speichern entstehen die Aufgaben zu dieser Zeile im gewählten Vorgang.

**Aktionen der Stammblatt-Zeile** (Menü „⋯“ an der Zeile): Vorgang zum Thema anlegen · Aufgaben aus Vorlage · Aufgabe
anlegen (im Themen-Vorgang der Zeile, mit ihren Beteiligten) · Frist vor Ablauf · Beteiligte/n verknüpfen.

**Aufgaben aus Vorlage:** Vorgänge bleiben die Themen der Akte; aus Vorlagen entstehen **Aufgaben**. „Aufgaben aus
Vorlage“ (Menü ▾ an der Person) oder „+ Aufgaben“ in einer Stammblatt-Zeile (passende Vorlagen oben): erst die Vorlage
wählen, dann den **Vorgang**, in den die Aufgaben kommen (aus einem Vorgang heraus – Menü ▾ am Vorgang – landen sie
direkt dort, die Vorlagen seines Themas stehen oben) – vorgeschlagen wird der offene Vorgang zum Thema (z. B.
„Krankenversicherung“), ein neuer Themen-Vorgang nur auf Wunsch, sonst an der Person. Die Aufgaben bekommen Fristen, die
Beteiligten der zuständigen Rolle (z. B. die Pflegekasse – die Aufgaben erscheinen dann auch dort) und die erste eine
Beschreibung aus Stammdaten und Erstgespräch (fehlende Angaben als „–“). Mitgeliefert sind 19 Vorlagen (Pflegegrad,
Schwerbehindertenausweis, Grundsicherung, Bürgergeld, Wohngeld, Rente, Rundfunkbefreiung, Zuzahlungsbefreiung,
Eingliederungshilfe, Heimaufnahme, Wohnungsauflösung, Schulden, P-Konto, Krankenhaus, Unterbringung, Widerspruch,
Bestellung mitteilen/Vermögen sichern, Weiterbewilligung, Hilfsmittel); unter **Aufgabenvorlagen** änderst du sie oder
legst eigene an (Aufgaben je Zeile „Name | Aufgabenart | Tage“).

**Die Aufgabe als Arbeitsplatz:** In der Aufgabe stehen Vorgang, Person, **Beteiligte** (Institutionen und Kontakte), die
**Dokumente** der Aufgabe (Panel „Dokumente“: Brief/Dokument mit Briefvorlage erstellen – liegt dann in der Aufgabe –,
vorhandenes verknüpfen, in ONLYOFFICE bearbeiten) und die **Akte** (Panel „Akte“: heutiger Stand der zugehörigen
Stammblatt-Zeile, „Neuer Stand“ übernimmt Daten direkt in die Akte). Mit *Ergebnis* und *Ergebnis gilt ab* wird beim
Erledigen automatisch ein neuer Stand der Stammblatt-Zeile angelegt (Dokumente der Aufgabe als Nachweis). Die
Stammblatt-Zeile zeigt ihre offenen Aufgaben und erledigte mit Ergebnis. **Fristen aus bis-Daten:** Hat ein
Stammblatt-Stand oder eine Rolle in der Akte ein „bis“, legt „Frist“ per Klick eine Aufgabe vor dem Ablauf an.

**Beteiligte (Rollen in der Akte):** Unter *Allgemein* stehen in den Listen **Institutionen** und **Personen** alle
Beteiligten der Person mit ihrer **Rolle in dieser Akte**. Im Zeilenmenü öffnet **„Rolle in der Akte“** den Dialog mit
allen Angaben, **„Frist vor Rollenende“** legt bei einer Rolle mit „bis“ eine Aufgabe vier Wochen vorher an, und „+“
fügt Beteiligte gleich mit Rolle hinzu. Wählst du dabei eine Institution, ist die Auswahl auf die Arten der Rolle
vorgefiltert (Krankenkasse → „Krankenkasse“, Hausarzt → „Arztpraxis/Klinik“, Vermieter → „Vermieter“ …; Filter
entfernbar, Zuordnung im Rollenkatalog `institutionsarten`). **Löschsperre:** Institutionen und Personen mit
einer Rolle in einer Akte (auch beendet) oder als Betreuungsgericht eingetragen lassen sich nicht löschen – die Meldung
nennt die Akten. Doppelte Einträge führst du mit **Zusammenführen** zusammen: Rollen mit allen Angaben und das
Betreuungsgericht wandern zum verbleibenden Eintrag. Zu jedem Eintrag gehören die Rolle (Hausarzt/-ärztin, Krankenkasse,
Vermieter/in, Angehörige/r …), ein **Zusatz** als
Qualifier (z. B. „Neurologie“, „Tochter“ – wichtig, wenn mehrere in derselben Rolle stehen), Aktenzeichen bzw.
Kundennummer, **Notfallkontakt** sowie *informiert am* und *Rückmeldung am*. Dieselbe Institution kann bei zwei Personen
verschiedene Rollen haben. In den Stammblatt-Zeilen erscheinen die Beteiligten der passenden Rollen („Hausarzt/-ärztin
(seit 2020): Dr. Meier“); **„+ Rolle“ in der Zeile** verknüpft eine Institution oder Person – auch neu angelegt –
mit vorausgewählter Rolle. Rollenkatalog: `metadata/app/betreuungRollen.json`, Zuordnung zu den Zeilen in
`betreuungStammblatt.json` (`rollen`). Platzhalter: `{{rolle.hausarzt}}`, `{{rolle.krankenkasse}}` … (Name, Zusatz,
Telefon, Aktenzeichen), `{{notfallkontakte.text}}`, Tabellenzeile mit `{{beteiligte.rolleZusatz}}`, `{{beteiligte.name}}`,
`{{beteiligte.telefon}}`, `{{beteiligte.email}}`, `{{beteiligte.aktenzeichen}}`, `{{beteiligte.informiertAm}}`,
`{{beteiligte.rueckmeldungAm}}`; in Stammblatt-Zeilen `{{merkmale.<bereich>.beteiligte}}`. Briefvorlage
**Notfallübersicht** (eine Seite zum getrennten Aufbewahren). Das Kontaktfeld *Rolle* bleibt die allgemeine Rolle der
Person im Adressbuch.

**Jedes Feld der Person ist ein Platzhalter:** `{{betreuter.<feldname>}}`, z. B. `{{betreuter.geburtsort}}`,
`{{betreuter.krankenversichertennummer}}`, `{{betreuter.sichtUnterstuetzung}}`, `{{betreuter.patientenverfuegungOrt}}` –
Datum deutsch, Mehrfachauswahl mit Komma, ja/nein, Verknüpfungen mit Namen. Den Feldnamen zeigt der Layout-Manager
(Administration → Entity Manager → Betreute Person → Felder). Felder, die ein Benutzer nicht lesen darf, bleiben leer.

### Regelmäßige Zahlungen

Im Panel **Zahlungen** an der betreuten Person erfasst du laufende Einnahmen und Ausgaben: Bezeichnung, von wem bzw. an
wen (Adressbuch), Betrag, Turnus, Beginn und Ende. Das Panel zeigt die zum **Stichtag** laufenden Zahlungen mit
Monatsbetrag (vierteljährlich, halbjährlich, jährlich umgerechnet), Summen und Überschuss bzw. Fehlbetrag; „alle
Zahlungen“ zeigt auch beendete und künftige.

- **Folgezahlung** (Knopf an der Zahlung, z. B. Rentenerhöhung, neue Miete): übernimmt alle Angaben, du änderst Betrag
  und Beginn; die bisherige Zahlung endet am Vortag.
- **Weiterbewilligung beantragen:** bei befristeten Leistungen ankreuzen – sechs Wochen vor dem Ende entsteht die Aufgabe.
- **Für das Stammblatt (B7a, B9):** *Position* (Lohn/Rente/Sozialleistungen, Miete oder Heimkosten, Energie,
  Versicherungen …), *Zahlweg* und *fällig am* (Tag), *Konto*; bei Ausgaben *Vertrags-/Kundennummer*, *Kündigungsfrist*
  und *Behalten / prüfen*. Versicherungen, Mitgliedschaften/Abonnements und Telefon/Internet erscheinen als Verträge (B9).
- **In Dokumenten:** Die Monatstabelle in Anfangs-, Jahres- und Schlussbericht füllt sich aus den Zahlungen (Summen als
  Formel). Die Briefvorlage **Übersicht laufende Zahlungen** erzeugt alle laufenden Zahlungen mit Summen als Dokument,
  z. B. als Anlage zu Bericht oder Antrag. Platzhalter für eigene Vorlagen: eine Tabellenzeile mit
  `{{einnahmen.bezeichnung}}`, `{{einnahmen.partner}}`, `{{einnahmen.betrag}}`, `{{einnahmen.turnus}}`,
  `{{einnahmen.monatlich}}`, `{{einnahmen.beginn}}`, `{{einnahmen.ende}}` wird je Zahlung wiederholt (ebenso
  `ausgaben.…`); dazu `{{einnahmen.summe}}`, `{{ausgaben.summe}}`, `{{zahlungen.saldo}}`, `{{stichtag}}`.

### Konten und Vermögen

Im Panel **Vermögen** an der betreuten Person (Reiter *Finanzen*) legst du **Vermögensposten** an: Konten, Depots,
Versicherungen, Sachwerte, Forderungen sowie Verbindlichkeiten (Kredite, Schulden), mit Bank bzw. Institut aus dem
Adressbuch, IBAN oder Vertragsnummer und gegebenenfalls „Eröffnet am“ und „Aufgelöst am“. Je Posten erfasst du **Stände**
(Stichtag, Betrag, Nachweis als Dokument), am Posten oder mit „+ Stand“ im Panel. Das Panel zeigt zum gewählten
**Stichtag** je Posten den letzten Stand bis zu diesem Tag, die Summen und das **Reinvermögen**; Posten ohne Stand sind
markiert. Ein überzogenes Konto trägst du mit negativem Betrag ein. Für das Stammblatt: bei Konten *Zugriff /
Vollmachten*, *P-Konto* und bei Anlagekonten *Sperrvereinbarung* (§ 1845 BGB, Befreiung § 1859 BGB); bei
Verbindlichkeiten (Schulden, B8) Gläubiger als Institut, *Nummer / Aktenzeichen*, *Titel / Pfändung*, *Rate* und
*nächster Schritt*.

- **Stammblatt B7–B9:** Die Vorlage **Stammblatt** füllt B7 (Konten und Vermögen), B7a (monatliche Einnahmen und Ausgaben
  je Position mit Zahlweg und Summen), B7b (Befreiungen aus den Themenkarten), B7c (Sicherung des Vermögens: die Aufgaben
  *Vermögenssicherung* mit Ergebnis), B8 (Schulden) und B9 (Versicherungen und Verträge) aus der Akte. Bei
  Vermögenssorge entstehen mit „Bestellt am“ die Prüfpunkte aus B7c als Aufgaben: Saldenbestätigungen zum
  Bestellungsstichtag, Vollmachten und Verfügungsberechtigte, Daueraufträge und Lastschriften, Sperrvereinbarung für
  Anlagekonten, auffällige Überweisungen vor der Bestellung. Platzhalter: `b7.*`, `b7a.*` (mit `b7a.einnahmen`,
  `b7a.ausgaben`), `b7b.*`, `b7c.*`, `b8.*`, `b9.*`.

- **Vermögensverzeichnis (§ 1835 BGB):** Briefvorlage mit Vermögen, Verbindlichkeiten, Reinvermögen, regelmäßigen
  Einnahmen und Ausgaben und der Versicherung der Richtigkeit. Im Briefdialog als **Stichtag** den Tag der Bestellung
  wählen; für später erworbenes Vermögen ein weiteres Verzeichnis zum Tag des Erwerbs.
- **Im Bericht:** Die Tabelle „Vermögensentwicklung“ in Jahres- und Schlussbericht füllt sich mit dem Reinvermögen zu
  Beginn und Ende des Berichtszeitraums.
- **Platzhalter für eigene Vorlagen:** eine Tabellenzeile mit `{{vermoegen.bezeichnung}}`, `{{vermoegen.art}}`,
  `{{vermoegen.institut}}`, `{{vermoegen.nummer}}`, `{{vermoegen.standVom}}`, `{{vermoegen.betrag}}`,
  `{{vermoegen.nachweis}}` wird je Posten wiederholt (ebenso `verbindlichkeiten.…`); dazu `{{vermoegen.summe}}`,
  `{{verbindlichkeiten.summe}}`, `{{vermoegen.rein}}`, `{{vermoegen.beginn}}`, `{{vermoegen.ende}}`.
- Der **Stichtag** im Briefdialog gilt für alle Berichte und Übersichten (Berichtszeitraum, Zahlungen, Vermögen).

### Betreuungsende

Setzt du den Aktenstatus auf **Aufgehoben**, **Abgegeben** oder **Verstorben**, entsteht einmal die Abschlussliste am
Vorgang „Rechtliche Betreuung“ (Aufgabenart *Betreuungsende*): Herausgabe von Vermögen und Unterlagen (an die Person,
die Nachfolge bzw. die Erben), Schlussrechnung, Mitteilungen an Bank und Leistungsträger; bei Abgabe der Schlussbericht,
beim Tod die Unterrichtung des Gerichts. Fällig ab „Betreuung/Amt endet am“ (beim Tod aus dem Sterbedatum gesetzt).
Offene Aufgaben bleiben offen und werden in „Offene Aufgaben prüfen“ aufgelistet. Danach entstehen keine Folgefristen mehr.

### Bestandslisten (Mitwirkungspflichten)

In der Liste der betreuten Personen öffnet **Bestandsliste** die Übersicht der geführten Betreuungen – **zu einem
Stichtag** (auch inzwischen beendete) oder **für einen Zeitraum** – mit Aktennummer, Aktenzeichen, Amtsgericht, Beginn
(eigene Bestellung) und Ende, ohne Namen. *CSV speichern* oder *Drucken / PDF*. Die halbjährliche Aufgabe *Meldung an
die Stammbehörde* erinnert daran und kehrt nach Erledigung ein halbes Jahr später wieder.

### Erstgespräch

An der Person öffnet **▾ → Erstgespräch** einen Dialog nach dem Formular „Erstgespräch und Stammblatt“ (Teil A):
**A1 Eckdaten** (Datum, Uhrzeit, Dauer, Ort, weitere Anwesende; Gericht, Bestellung, Anfangsbericht, Überprüfung,
Aufgabenbereiche, Einwilligungsvorbehalt aus der Akte; Verständigung), **A2 Ankommen** (Checkliste), **A3 Sicht der
Person** (acht Fragen), **A4 Akutcheck** (elf Themen mit Handlungsbedarf ja/nein, nächstem Schritt und Frist) und
**A5 Absprachen** (Erreichbarkeit, Kontakte, Zusagen, was die Person selbst übernimmt, nächster Termin, persönlicher
Eindruck). Sicht, Verständigung und Absprachen sind aus der Akte vorbelegt und werden dort gespeichert. Beim Speichern
entsteht ein **Termin „Erstgespräch“** (abgehalten, zählt als persönlicher Kontakt) mit Ort, Anwesenden, Ankommen,
Akutcheck, Zusagen und Eindruck; je Akut-Thema mit „ja“ eine **Aufgabe** (Art *Akutcheck*, hohe Priorität, ohne Datum in
drei Tagen) an der passenden Stammblatt-Zeile bzw. im Themen-Vorgang; ein angegebener nächster Termin wird geplant.
Die Vorlage **Erstgespräch** druckt Teil A und Teil C (informierte Stellen aus den Beteiligten, Genehmigungen, Fristen)
aus der Akte. Ist die **Vermögenssorge** angeordnet, entstehen mit „Bestellt am“ zusätzlich die Aufgaben *Banken
informieren, Konten sichern* und *Versicherungen und Verträge sichten*, mit Postangelegenheiten *Post umleiten
(Nachsendeauftrag)* (Art *Vermögenssicherung*).

### Gesprächsführung

An der Person führen **▾ → Stammdaten aktualisieren** und **▾ → Jahresbericht-Gespräch** Schritt für Schritt durch ein
Gespräch (Zurück/Weiter, Schrittleiste; ein abgebrochenes Gespräch bleibt als Entwurf im Browser und lässt sich
fortsetzen). Zum Schluss wird es ein Kontakt. Nach dem **Erstgespräch** schließt sich auf Wunsch (Schalter am
Ende, vorbelegt) „Stammdaten erfassen“ an; die Änderungen stehen dann am Kontakt des Erstgesprächs.
- **Stammdaten aktualisieren:** je Bereich der Stammdaten die Felder der Person und die Einschätzung (Ist-Stand,
  Ressourcen, Wunsch). Geänderte Felder stehen im Änderungsprotokoll; eine geänderte Einschätzung wird ein neuer Stand
  ab heute, der alte bleibt im Verlauf.
- **Jahresbericht-Gespräch:** die Gliederung des Jahresberichts 1–7 mit Ausfüllhinweisen, je Abschnitt Sicht der
  betreuten Person, eigene Beobachtung und fachliche Einschätzung; daneben die Antworten des letzten Gesprächs
  („übernehmen“) und Angaben aus der Akte; zum Schluss die Einschätzung (7.3). Die Antworten füllen die Vorlage
  **Jahresbericht** (`{{gespraech.1.1}}` … `{{gespraech.7.3}}`, einzelne Perspektiven `{{gespraech.1.1.sicht}}`,
  Kästchen `{{gespraech.kasten.0}}`–`4`) aus dem letzten Gespräch im Berichtszeitraum.

### Registrierung nach dem BtOG

Im Menü **Registrierung** legt jede Betreuerin und jeder Betreuer die eigene Registrierung als beruflicher Betreuer an
(die Leitung sieht alle): Stammbehörde, registriert am, Aktenzeichen, zeitlicher Umfang und Organisation; Führungszeugnis
und Schuldnerauskunft zuletzt vorgelegt am; Berufshaftpflicht (Versicherer, Nummer, Mindestdeckung 250.000 €/1 Mio. €
geprüft, Verlängerung am); Sachkunde bei vorläufiger Registrierung als Vereinsmitarbeiter:in; Ergebnis der
VBVG-Feststellung und wann die Stammbehörde informiert wurde; Nachweise als Dokumente. Daraus entstehen Aufgaben
(Art *Registrierung (BtOG)*, an die Person):

- **Alle drei Jahre** Führungszeugnis, Schuldnerverzeichnis-Auskunft und Erklärung zu Insolvenz-, Ermittlungs- und
  Strafverfahren vorlegen (§ 25 Abs. 2 BtOG), sechs Wochen vor dem Stichtag – erledigt setzt sie „zuletzt vorgelegt“
  auf heute, die nächste entsteht drei Jahre später.
- **Berufshaftpflicht** vier Wochen vor Verlängerung/Ablauf prüfen (§ 23 Abs. 1 Nr. 3).
- **Sachkunde** vollständig nachweisen binnen eines Jahres ab Registrierung (§ 23 Abs. 4), zwei Monate vorher.
- **VBVG-Feststellung** der Stammbehörde mitteilen (§ 25 Abs. 3), binnen 14 Tagen – erledigt setzt „informiert am“.
- Die **halbjährliche Bestandsmeldung** (§ 25 Abs. 1) gibt es je Person; nach Erledigung folgt die nächste.

Änderungen, die sich auf die Registrierung auswirken können (Umfang, Organisation, Sitz, Versicherung), sind der
Stammbehörde unverzüglich mitzuteilen (§ 25 Abs. 1 BtOG).

### Akte drucken und Übergabepaket

An der Person (Menü ▾):

- **Akte drucken:** Bereiche wählen (Stammdaten und Betreuung, Stammblatt, Beteiligte, Ziele und Maßnahmen, Finanzen,
  Vorgänge und Aufgaben, persönliche Kontakte, Dokumentenliste) und den Stand; es entsteht ein PDF mit allen
  ausgefüllten Angaben (Werte wie in der Oberfläche) als internes Dokument der Person und öffnet sich zum Drucken.
- **Übergabepaket (ZIP):** alle Daten der Akte als JSON (je Bereich eine Datei: Person, Stammblatt, Angaben, Ziele,
  Zahlungen, Vermögen mit Ständen, Genehmigungen, Vorgänge, Aufgaben, Kontakte, Beteiligte mit Stammdaten, Dokumente),
  der Aktenauszug als HTML, auf Wunsch die Dokumentdateien und eine LIESMICH-Datei – für Abgabe, Betreuerwechsel oder
  Archiv. Braucht das Recht, die Akte zu bearbeiten; der Abruf wird im Verlauf der Person vermerkt. Das Paket enthält
  Gesundheitsdaten: nur verschlüsselt weitergeben und nach Gebrauch löschen.
- **Paket einspielen** (Knopf in der Liste der betreuten Personen): ZIP wählen, dann zeigt eine Vorschau Person,
  Umfang, mögliche Doppelte (gleicher Name und Geburtsdatum oder gleiches Aktenzeichen – dann ausdrücklich bestätigen)
  und je Beteiligtem einen passenden Eintrag im Adressbuch (gleicher Name und Ort bzw. E-Mail) oder „neu anlegen“.
  Es entsteht immer eine **neue Akte** mit neuer Aktennummer; vorhandene Akten bleiben unverändert. Offene Aufgaben
  werden dir zugewiesen; automatische Fristen und Standardvorgänge entstehen nicht zusätzlich. Dokumente kommen mit
  Datei in die Akte und lassen sich danach in paperless ablegen. Nicht im Paket und damit nicht dabei: Vergütungen,
  E-Mails, Verlauf. Pakete bis 500 MB.

### Serienbrief

In der Personenliste öffnet **Serienbrief** einen Dialog. Markierte Personen werden übernommen. Du wählst:
- eine Briefvorlage, den Betreff und den Text. Im Standardbrief steht der Text zwischen Anrede und Grußformel; eigene
  Vorlagen brauchen dafür den Platzhalter `{{brief.text}}`.
- an wen der Brief geht: **an die betreuten Personen selbst** (Rundschreiben, z. B. Urlaub oder neue Büroanschrift)
  oder **an die Beteiligten einer Rolle** in jeder Akte (Jahresanfrage, z. B. alle Banken: Kontoauszüge zum
  Jahresende; alle Krankenkassen: Zuzahlungsbefreiung).
- welche Akten: alle laufenden, nur deine oder die markierten.

Die **Vorschau** zeigt jedes Paar aus Akte und Empfänger. Fehlt eine Anschrift, ist das Paar abgewählt. Hat ein
Empfänger eine E-Mail-Adresse, lässt sich **per E-Mail** ankreuzen.

Beim **Erstellen** passiert Folgendes:
- Jeder Brief entsteht wie ein Einzelbrief als Dokument in seiner Akte.
- Die Briefe für die Post kommen als **Sammel-PDF** zum Drucken (ein Dokument „Serienbrief … (Sammel-PDF)“).
- Für Empfänger per E-Mail entstehen **E-Mail-Entwürfe** mit dem Brief als PDF. Du prüfst sie unter E-Mails ›
  Entwürfe und verschickst sie mit **E-Mails senden** über dein Postfach.

Ein Brief braucht ein bis zwei Sekunden für die PDF-Umwandlung; der Dialog zeigt den Fortschritt.

### E-Mail in der Akte

E-Mails kommen über die Postfächer von EspoCRM herein (Administration → Persönliche bzw. Gruppen-E-Mail-Konten) und
werden einer Akte zugeordnet:

**Automatisch,** wenn es eindeutig ist, in dieser Reihenfolge:
1. das gerichtliche Aktenzeichen oder „Akte 12“ steht im Betreff;
2. die Mail kommt von der Adresse der betreuten Person;
3. die Mail kommt von einer Institution oder Person, die nur in einer Akte beteiligt ist.

Antworten auf Mails aus dem CRM finden über das Aktenzeichen im Betreff zurück. Passt mehreres oder nichts, bleibt die
Mail offen.

**Von Hand:** In der E-Mail-Liste öffnet **E-Mails zuordnen** die offenen Mails der letzten 90 Tage. Mit einem Klick
auf einen Vorschlag ordnest du sie zu, oder über „Andere …“ mit Personensuche und optional einem Vorgang. An einer
einzelnen Mail geht das auch über Menü ▾ **Akte zuordnen**.

**Ablage in paperless:** Zugeordnete Mails, eingehend wie gesendet, legt ein Job alle 5 Minuten als EML in paperless ab,
mit Personen-Tag, Absender bzw. Empfänger als Korrespondent und Vorgang. Tika und Gotenberg machen sie durchsuchbar.
Anhänge eingehender Mails (PDF, Office, Bilder ab 100 KB) kommen zusätzlich einzeln in den **Posteingang**, mit der
Person vorbelegt. Dort werden Bescheide wie Scans auf Widerspruchsfristen geprüft.

**Faxe senden:** Mit einem Fax-Anbieter, der Mails als Fax weiterschickt (Mail-zu-Fax), trägst du unter
*Administration → E-Mail → Eingangswege* die **Mail-zu-Fax-Adresse** als Muster ein, z. B. `{nummer}@fax.anbieter.de`
(`{nummer}` = Faxnummer international ohne „+“, `{national}` = mit führender 0). Dann gibt es im Briefdialog **Als Fax
senden** und am Dokument **Per Fax senden**: Du wählst einen Beteiligten mit Faxnummer (Telefonnummer der Art „Fax“ an
Institution oder Kontakt), und das Schreibfenster öffnet sich mit der richtigen Adresse und dem Dokument als PDF.

**E-Mails per Drag-and-Drop:** Eine Mail aus Apple Mail, Outlook für Mac oder Thunderbird (in Outlook im Web:
„Herunterladen“) ziehst du auf die Liste im Reiter **Dokumente** einer Person oder eines Vorgangs. Sie wird wie eine
abgerufene Mail eingelesen (Absender, Datum, Anhänge), der Akte zugeordnet und landet in wenigen Minuten in paperless.
Dieselbe Mail ein zweites Mal ergibt kein Duplikat. Outlook für Windows (.msg) geht noch nicht – dort die Mail an das
Postfach des CRM weiterleiten.

**Fax und eBO aus dem Postfach:** Unter Administration → **Eingangswege (Fax, eBO)** trägst du die Absender deines
Fax-zu-Mail-Dienstes bzw. der Weiterleitung deines eBO-Programms ein (genaue Adresse oder `@domain`). Mails von dort
legt paperless mit dem Dokumenttyp **Fax** bzw. **eBO** ab, ihre Anhänge ebenso; alle übrigen Mails bekommen den Typ
**E-Mail** (ihre Anhänge ordnet paperless selbst ein).

**Senden aus der Akte:**
- an der Person Menü ▾ **E-Mail schreiben**: Empfänger aus den Beteiligten mit Rolle, Betreff „Betreuung Name, Az. …“;
- am Dokument Menü ▾ **Per E-Mail senden**: die Datei als Anhang, Office-Dateien wahlweise als PDF;
- im Briefdialog **Als E-Mail senden**: der fertige Brief als PDF, der Empfänger des Briefs ist vorgewählt.

Gesendet wird über dein Postfach. Die Mail hängt danach an der Akte und wird ebenfalls abgelegt. Beim Löschen einer
Akte werden ihre E-Mails mitgelöscht.

### Auswertungen

Der Reiter **Organisation → Auswertung** zeigt Kennzahlen für einen Zeitraum. Schnellwahl: laufendes Jahr, Vorjahr, letztes
Quartal oder 12 Monate; frei wählbar über die Datumsfelder. Stichtag ist das Ende des Zeitraums.

- **Fallbelastung:** zum Stichtag geführte Akten je zuständiger Person. Aufgeteilt nach mittellos und nicht mittellos
  und nach Wohnform (stationär oder andere), dazu die im Zeitraum neuen und beendeten Betreuungen. Beginn und Ende
  werden wie in der Bestandsliste ermittelt.
- **Fristeneinhaltung:** Aufgaben mit Fälligkeit im Zeitraum, aufgeteilt in rechtzeitig erledigt, verspätet erledigt,
  überfällig und noch offen. Die Quote ist der Anteil rechtzeitig erledigter Aufgaben unter den bis heute fälligen. Das
  gibt es je Mitarbeiter:in und je Fristart.
- **Vergütungen:** beantragt, festgesetzt und bezahlt im Zeitraum. Beim Bezahlten getrennt nach Staatskasse und
  betreuter Person. Dazu die zum Stichtag offenen Forderungen und die durchschnittliche Dauer vom Antrag bis zur
  Zahlung.
- **Persönliche Kontakte:** je geführter Akte die Termine und Telefonate im Zeitraum und der letzte Kontakt. Akten ohne
  Kontakt seit mehr als drei Monaten stehen oben, in Rot.

Jeder Abschnitt lässt sich als CSV herunterladen (Semikolon, für Excel). Admins und Büro/Verwaltung sehen alle
Mitarbeiter:innen, Betreuer:innen nur ihre eigenen Akten, Aufgaben und Abrechnungen.

Admins und Büro können außerdem **eingrenzen** (Suchfelder *Team* und *Mitarbeiter:in*) und **je Team** statt je
Mitarbeiter:in gliedern. Maßgeblich sind die Teams der Akte; Aufgaben und Vergütungen zählen zum Team ihrer Akte. Eine
Akte in mehreren Teams zählt in jedem Team, die Summe zählt sie einmal.

### Vertretung

Unter **Organisation → Vertretung** („Vertretung eintragen“) trägst du ein, wer dich von wann bis wann vertritt, und den Anlass (Urlaub, Krankheit,
Fortbildung, Sonstiges). Ohne Admin-Recht geht das nur für die eigene Abwesenheit, Admins können es für alle.

So läuft eine Vertretung ab:
- **Am ersten Tag** wird die Vertreter:in Mitglied in deinen Teams. Sie sieht damit deine Akten mit den Rechten ihrer
  eigenen Rolle; eine Praktikant:in mit „Nur lesen“ kann also nur lesen. Liegt der Beginn heute oder früher, gilt das
  sofort.
- **Nach dem letzten Tag** werden ihr die Teams wieder entzogen. Teams, in denen sie schon vorher war, bleiben.
  Überschneiden sich zwei Vertretungen, bleibt ein Team so lange, wie eine davon es braucht.
- Die Vertreter:in bekommt eine **Benachrichtigung**.
- **Deine Aufgaben** bleiben bei dir. Die Vertretung sieht die offenen, bis zum Ende fälligen Aufgaben an der
  Vertretung (Panel „Offene Aufgaben bis zum Ende“) und im Dashlet **Vertretung**, das sich jede:r auf die Startseite
  legen kann.

Wenn jede:r Betreuer:in ein eigenes Team hat, sieht die Vertretung genau deren Akten. Bei einem gemeinsamen Büro-Team
sieht sie das ganze Team.

**Übergabebericht:** Das Panel „Übergabebericht“ an der Vertretung zeigt je Akte, für die du zuständig bist, was die
Vertreter:in im Zeitraum getan hat: Aufgaben angelegt und erledigt, Kontakte, Dokumente, gesendete E-Mails,
Einschätzungen und Änderungen an der Akte. Er wird aus den vorhandenen Daten gelesen, gilt also auch für frühere
Vertretungen. **Als PDF ablegen** legt ihn als Dokument ab, verknüpft mit diesen Akten. Endet die Vertretung,
bekommst du eine Benachrichtigung mit der Zahl der Einträge.

### Änderungsprotokoll

Was sich an einer Akte ändert, bleibt nachvollziehbar.

**Felder:** Bei diesen Feldern speichert EspoCRM jede Änderung mit altem und neuem Wert, wer sie gemacht hat und wann:
- an der Person: Name, Geburtsdaten, Anschrift, E-Mail, Telefon, Angaben zum Verfahren, Vorsorge und Wünsche, Sucht,
  Therapien und Leistungen;
- Angaben wie Diagnosen und Medikamente;
- Vermögensposten, Stände und Kontobewegungen;
- Genehmigungen und Zahlungen.

Zu sehen ist das über Menü ▾ „Audit-Protokoll anzeigen“, für die Rolle Betreuer/in und für Admins. Die freien Texte der
persönlichen Sicht, Biografie und Interessen werden nicht protokolliert. Das Protokoll würde sonst jede alte Fassung
dieser Texte aufheben.

**Verlauf der Person:** Hier steht, was das Feldprotokoll nicht erfasst:
- Angaben, Vermögensposten, Stände, Genehmigungen, Zahlungen und Stammblatt-Zeilen, die angelegt oder gelöscht wurden;
- Beteiligte, die hinzugefügt, entfernt oder geändert wurden, mit Rolle, Zeitraum und Notfallkontakt jeweils alt → neu;
- je eingelesenem Kontoauszug ein Eintrag; Kontobewegungen von Hand und aus der Kasse einzeln.

Mit der Löschung einer Akte wird auch ihr Protokoll gelöscht.

### Aufbewahrung und Löschung

Wird eine Akte beendet (Aufgehoben, Abgegeben, Verstorben, Archiviert), bekommt sie das Feld **Aufbewahrung bis**:
- Grundlage ist das Ende des Jahres, in dem die Betreuung endete. Dazu kommen 10 Jahre, oder 30 Jahre, wenn die Akte
  Genehmigungen zu Unterbringung, freiheitsentziehenden oder ärztlichen Maßnahmen enthält (§ 199 BGB, Empfehlung des
  BdB).
- Die Frist endet nie vor der Steuerfrist der letzten Vergütungsabrechnung (8 Jahre).
- Du kannst den Wert ändern. Ein geänderter Wert bleibt, bis die Akte wieder aktiv wird.

Ist die Frist abgelaufen, bekommt die zuständige Person die Aufgabe **Akte zur Löschung freigeben**. Freigeben können nur
Administrator:innen, an der Person über Menü ▾ **Zur Löschung freigeben**:
- Der Dialog zeigt, was gelöscht wird, und bietet vorher das Übergabepaket an.
- Gelöscht wird endgültig: die Akte mit allen Einträgen, Vorgängen, Aufgaben, Kontakten, Verlauf, Vergütungsabrechnungen
  und Dokumenten, dazu Personen, die nur in dieser Akte vorkommen.
- In paperless werden die Dokumente der Person gelöscht, auch aus dem Papierkorb, und danach ihr Tag. Gehört ein
  Dokument auch zu einer anderen Person, wird nur der Tag dieser Person entfernt.
- Institutionen bleiben.
- Als Nachweis bleibt ein **Löschprotokoll** ohne Namen (`#BetreuungLoeschung`, nur für Admins).

In Datensicherungen bleiben die Daten, bis die jeweilige Sicherung abläuft.

### Eine Anmeldung für CRM und paperless (Pocket ID)

Mit **Pocket ID** meldest du dich einmal per Passkey an (Touch ID/Face ID, kein Passwort) und bist danach in CRM und
paperless drin. Pocket ID läuft als weiterer Dienst neben paperless (`http://localhost:1411`). Einrichten:

```bash
bash tools/anmeldung-einrichten.sh
```

Das Skript führt durch die Schritte, die nur du machen kannst (Konto mit Passkey, Gruppe `betreuung-admin`, die Apps
„Betreuung CRM“ und „paperless“), und trägt danach alles ein. Admins können sich im CRM weiter mit Benutzername und
Passwort anmelden – der Notausgang, falls Pocket ID einmal nicht läuft. Abmelden im CRM meldet nur das CRM ab; die nächste
Anmeldung fragt wieder nach dem Passkey. `--zurueck` stellt alles wieder auf die
eigenen Passwörter. Sichere das Docker-Volume `pocket-id-data` mit, sonst sind Passkeys und Apps weg. Hintergrund:
[ADR 0020](docs/adr/0020-eine-anmeldung-mit-pocket-id.md).

### Thema „Betreuung“

Das Thema **„Betreuung (hell/dunkel nach System)“** ist nach der Installation Standard (unter **Einstellungen → Thema** änderbar): eine ruhige Gestaltung nach
Apple-Vorbild mit Systemschrift, Systemblau und Karten statt Rahmen, die automatisch hell oder dunkel ist – wie Mac
oder iPhone eingestellt sind. Die Bedienelemente folgen dem Vorbild: Reiter als Segment-Steuerung, Ja/Nein-Felder als
Umschalter, Dialoge mit runden Ecken, die auf dem Handy von unten kommen. Es folgt den Systemeinstellungen „Bewegung
reduzieren“, „Transparenz reduzieren“ und „Kontrast erhöhen“. Alle Text-Farb-Paare halten den Kontrast nach WCAG AA. Die Farbwerte stammen aus
`dickwu/apple-design-skill` (MIT); Apple-Schriften und -Symbole werden nicht eingebunden.

### Unterwegs (Hausbesuch am Handy)

Der Menüpunkt **Unterwegs** ist für das Smartphone gemacht: Person suchen (Name oder Aktenzeichen; ohne Suchbegriff
deine Akten, die mit dem längsten Abstand zum letzten Kontakt zuerst – ohne eigene Akten alle, die du lesen darfst).
Zur Person stehen Anschrift mit Kartenlink, Telefon und E-Mail zum Antippen, Notfallkontakte, Hausarzt, Pflegedienst,
Einrichtung und Krankenkasse mit Telefon, notfallrelevante Diagnosen, Allergien und Medikamente sowie die nächsten
offenen Aufgaben (zum Abhaken). **Kontakt erfassen** legt einen abgehaltenen Termin an (Art, Datum, Uhrzeit, Dauer,
Notiz) – er zählt als persönlicher Kontakt. **Foto aufnehmen** öffnet die Kamera, **Dokument hochladen** nimmt Bilder
oder PDFs; beides wird als Dokument der Person abgelegt.

Auf dem Handy liegen **Kontakt**, **Scannen**, **Foto** und **Hochladen** in einer Leiste am unteren Rand, wie bei
iPhone-Apps.

**Dokument scannen** macht aus Fotos ein sauberes PDF: Seite fotografieren (Blatt auf dunklem Untergrund, von oben),
die erkannten Ecken bei Bedarf mit dem Finger nachziehen, Schwarzweiß, Graustufen oder Farbe wählen und „Seite
übernehmen“. Mehrere Seiten werden ein PDF, das mit der Person als Tag in den paperless-Posteingang geht; paperless
erkennt den Text. Ohne paperless-Verbindung landet es als Dokument in der Akte. Das Bild wird nur auf dem Handy
bearbeitet (OpenCV.js, mit der Erweiterung ausgeliefert, Apache-2.0, beim ersten Scan einmal geladen, ca. 10 MB). „Ganze Akte öffnen“ führt in die normale Ansicht.

### Haushaltsbuch, Kassenbuch und Rechnungslegung

Am Vermögensposten (z. B. Girokonto) zeigt das Panel **Kontobewegungen** alle Ein- und Ausgänge im Zeitraum mit Bestand.
**Kontoauszug importieren** liest CAMT.053 (XML), die CSV der Sparkassen (CSV-CAMT) und der Volks-/Raiffeisenbanken; andere
CSV-Dateien ordnest du beim ersten Mal Spalte für Spalte zu (wird je Konto gemerkt). Schon vorhandene Umsätze werden
erkannt, die IBAN der Datei muss zum Konto passen, ein Endsaldo wird als Stand übernommen. Die Kategorie kommt aus der
passenden regelmäßigen Zahlung, aus früheren Zuordnungen (gleiche IBAN oder Gegenseite) oder aus Stichwörtern; Bewegungen
zu eigenen Konten sind Umbuchungen. Ohne Treffer klickst du auf „zuordnen“.

**IBAN:** Institutionen und Kontakte haben das Feld **IBANs** (mehrere möglich), Konten das Feld **IBAN**; von Hand
eingetragene IBANs werden auf die Prüfziffer geprüft. Beim Import wird die Gegenseite einer Buchung über ihre IBAN mit
der Institution, dem Kontakt oder der betreuten Person (über ihr Konto) verknüpft, wenn das eindeutig ist. Ist eine IBAN
unbekannt, hängst du sie in der Liste mit „zuordnen: Institution · Kontakt“ an den passenden Eintrag; alle Buchungen
mit dieser IBAN folgen.

Die **Barkasse** ist ein Vermögensposten der Art „Bargeld“: dort **Kassenbuchung** mit Beleg (Foto/PDF) und je Ausgabe
eine **Quittung** als PDF zum Unterschreiben.

Das Panel **Haushaltsbuch** an der Person (Reiter Finanzen) fasst Konten und Kasse für einen Zeitraum zusammen: Anfang,
Einnahmen, Ausgaben, Umbuchungen, Ende und Abgleich mit dem letzten Kontostand. Die Briefvorlage **Rechnungslegung
(§ 1865 BGB)** erzeugt daraus die Anlage ans Gericht (Stichtag = letzter Tag des Rechnungsjahres) mit Prüfhinweisen.

### Kalender-Abo und Kontakte fürs Handy

**Kalender-Abo** (Knopf oben auf der Kalenderseite): deine Termine (60 Tage zurück bis ein Jahr voraus) und
offenen Aufgaben mit Frist als Abo-Link für Handy, Outlook oder Thunderbird – nur lesen, Notizen stehen nie darin. Wie
die betreute Person erscheint, stellst du selbst ein: Aktenzeichen (Standard), Initialen und Aktenzeichen oder Name (nur
dann auch mit Ort); auch Namen in Aufgabentiteln werden ersetzt. Der Link ist der Zugang und wird nur beim Erzeugen
angezeigt (gespeichert wird ein Hash); „Neuen Link erzeugen“ macht den alten ungültig, „Abo beenden“ schaltet ihn ab. Das
Handy muss den Server erreichen können (`siteUrl` in `data/config.php`).

**Kontakte als vCard** (Menü ▾ an der Person, auch auf der Seite „Unterwegs“): die aktiven Beteiligten als `.vcf` fürs
Adressbuch, mit Rolle und der Person (so wie im Kalender-Abo eingestellt) in der Notiz.

### Persönliche Kontakte

Termine, Telefonate und Aktennotizen sind **Kontakte** (früher „Kontaktnachweise“, ADR 0019): Feld *Kontaktart* (Hausbesuch, im Büro,
Klinik/Heim, Telefonat, Video, schriftlich, Begleitung, Fallkonferenz, Aktennotiz) und *mit wem* – **mit der betreuten
Person** oder **für die Person** mit Dritten (dann mit Gesprächspartner/in aus dem Adressbuch). Der Reiter **Persönliche
Kontakte** an der Person zeigt alle, mit Filtern und Schnellerfassung (Hausbesuch, Telefonat, Telefonat für die Person,
Aktennotiz). Stattgefundene Kontakte *mit der Person* (ohne Aktennotizen) ergeben **Letzter persönlicher Kontakt** mit
„vor … Tagen“; ist das bei einer aktiven Akte länger als drei Monate her (oder noch nie erfasst), steht es rot. Im
Bericht stehen sie unter `{{kontakte}}` (6.1), Kontakte mit Dritten unter `{{kooperation}}` (6.2).
Die Frist änderst du in `data/config.php` mit `'betreuungKontaktWarnungMonate' => 2`.

## Benutzer einrichten

1. Lege unter **Administration → Teams** pro Vertretungsgruppe ein Team an.
2. Weise unter **Administration → Benutzer** jedem Mitarbeitenden eine Rolle und ein Team zu, und **setze dieses Team als Standard-Team.** Ohne Standard-Team lehnt EspoCRM das Anlegen ab („Assignment failure“).
3. Betreuer/in und Vertretung kommen ins selbe Team. Betreute Personen ordnest du diesem Team zu.

Die drei Rollen regeln alle Bereiche, und der **strenge Rechtemodus** ist eingeschaltet: Was eine Rolle nicht
ausdrücklich erlaubt, ist gesperrt. „Nur lesen“ sieht nur Akten des eigenen Teams und ändert nichts.

**Anmeldung:** Über Pocket ID (Passkey) genügt ein Schritt. Wer sich mit **Benutzername und Passwort** anmeldet (bei
Admins der Notausgang), braucht zusätzlich einen **Code aus einer Authentifizierungs-App** (z. B. Apple Passwörter,
Google Authenticator); beim ersten Mal führt EspoCRM durch die Einrichtung. Ändern lässt sich das unter
Administration → Authentifizierung.

**Nur dieser Rechner:** EspoCRM ist nur auf dem Mac selbst erreichbar (`127.0.0.1`), nicht aus dem WLAN; paperless,
ONLYOFFICE und Pocket ID ebenso. Für Handy und unterwegs braucht es einen Fernzugang (geplant).

## Sichern und Wiederherstellen

`tools/sicherung.sh` sichert EspoCRM (Datenbank, `data/` samt Anhängen und Konfiguration, eigene Anpassungen),
paperless, Pocket ID und die Geheimnisse der Dienste (`dienste.env`) – **jeden Teil verschlüsselt mit
[age](https://age-encryption.org)** direkt ins Ziel; unverschlüsselt landet nichts auf einer Platte (ADR 0021).
Das Ziel muss außerhalb dieses Rechners liegen: externes Laufwerk oder NAS, eingehängt unter `/Volumes/…`. Fehlt es oder
liegt es auf derselben Platte, bricht die Sicherung mit einem Fehler ab.

**Einmalig: Schlüssel erzeugen** (`brew install age`, dann im eigenen Terminal, weil age die Passphrase abfragt):

```bash
bash tools/sicherung.sh --schluessel /Volumes/STICK/betreuung-sicherung.age
```

Das erzeugt ein Schlüsselpaar. Der **öffentliche** Schlüssel kommt nach
`~/Library/Application Support/Betreuung/sicherung-empfaenger.txt` – damit verschlüsselt der Rechner jede Sicherung,
entschlüsseln kann er sie nicht. Der **private** Schlüssel landet, mit einer Passphrase geschützt, auf dem Stick (das
Skript verweigert die eigene Platte und das Sicherungslaufwerk). So bewahrst du ihn auf:

- **Getrennt von den Sicherungen und vom Rechner**: Stick nicht am Rechner oder NAS stecken lassen. Wer Rechner oder
  NAS stiehlt, kann die Sicherungen dann nicht lesen.
- **Zweite Kopie**: Die Datei ist Text – ausdrucken oder auf einen zweiten Stick an einem anderen Ort.
- **Passphrase** im Passwortmanager oder versiegelt bei den Unterlagen, nicht auf dem Stick.
- **Ohne Schlüssel und Passphrase sind alle Sicherungen wertlos.** Für eine Vertretung kann ein zweiter öffentlicher
  Schlüssel als weitere Zeile in `sicherung-empfaenger.txt` stehen; dann kann jeder der beiden Schlüssel entschlüsseln.

**Sichern:**

```bash
SICHERUNG_ZIEL=/Volumes/Sicherung bash tools/sicherung.sh            # jetzt; letzte Zeile = Ordner der Sicherung
SICHERUNG_ZIEL=/Volumes/Sicherung bash tools/sicherung.sh --einrichten
```

`--einrichten` sichert täglich um 12:30 und zusätzlich, sobald ein Laufwerk eingehängt wird – jeweils nur, wenn die
letzte Sicherung älter als 20 Stunden ist. Ist das Ziel nicht da, erscheint eine Mitteilung; Protokoll in
`~/Library/Logs/Betreuung/sicherung.log`. Ältere Sicherungen als 30 Tage (`SICHERUNG_TAGE`) werden im Ziel gelöscht.
Abschalten mit `--entfernen`.

| Datei im Ordner der Sicherung | Inhalt |
|---|---|
| `espocrm.sql.gz.age` | EspoCRM-Datenbank |
| `espocrm-dateien.tar.gz.age` | `data/` ohne Zwischenspeicher und Protokolle (Anhänge, Konfiguration), `custom`, `client/custom` |
| `paperless.zip.age` | paperless-Export: Originale, Archiv-PDFs, Tags, Korrespondenten, Einstellungen, Papierkorb |
| `pocket-id.zip.age` | Pocket ID: Konten, Passkeys, Apps |
| `dienste.env.age` | Zugangsdaten und Geheimnisse der Dienste |
| `pruefsummen.sha256` | Prüfsummen der verschlüsselten Dateien |

**Prüfen:**

- `bash tools/sicherung.sh --pruefen [ORDNER]` – Prüfsummen der neuesten Sicherung, ohne Schlüssel. Zeigt
  Beschädigung, nicht ob die Wiederherstellung gelingt.
- **Probelauf** (etwa monatlich und nach jedem Update, mit dem Stick):
  `bash tools/wiederherstellung.sh --test /Volumes/Sicherung/2026-12-14_1230 --schluessel /Volumes/STICK/betreuung-sicherung.age`
  spielt die Sicherung in eine leere, getrennte Testinstanz ein – EspoCRM unter http://localhost:8092 (eigener Ordner
  `~/Sites/espocrm-test`, eigene Datenbank), paperless und Pocket ID im Compose-Projekt `betreuung-test` (Ports 18000
  und 11411, eigene Volumes). Sie ruft keine Mails ab, schickt keine paperless-Webhooks und spricht nur mit den
  Testdiensten. Geprüft werden Zahlen und Anhangsdateien, Anmeldung über die API, paperless-Dokumente, der Abruf eines
  Originals aus dem Test-paperless durch das Test-CRM (Prüfsumme) sowie Konten, Apps und Passkeys in Pocket ID. Danach
  wird die Testinstanz abgebaut; mit `--behalten` bleibt sie zum Ansehen stehen, `--abbauen` entfernt sie.

**Wiederherstellen** auf einem neuen Rechner (oder beim Umzug) – dieselben Schritte wie der Probelauf, mit den
eigenen Pfaden; EspoCRM installiert (`tools/install-espocrm-macos.sh`) mit **leerer** Datenbank, Dienste installiert:

```bash
S=/Volumes/Sicherung/2026-12-14_1230
ID="$(age -d /Volumes/STICK/betreuung-sicherung.age)"          # fragt die Passphrase; Schlüssel nur im Speicher
ent() { age -d -i <(printf '%s\n' "$ID") "$S/$1.age"; }
E=~/Library/Application\ Support/Betreuung/dienste.env
dc() { docker compose -f tools/dienste/compose.yaml --env-file "$E" "$@"; }

ent dienste.env > "$E"; chmod 600 "$E"
ent espocrm.sql.gz | gunzip | mariadb espocrm
ent espocrm-dateien.tar.gz | tar -xzf - -C ~/Sites/espocrm
# Pocket ID: Import nur bei gestopptem Dienst (sonst beendet er ihn mitten im Container)
dc stop pocket-id
ent pocket-id.zip | dc run --rm --no-deps -T pocket-id /app/pocket-id import --path - --yes
dc start pocket-id
# paperless: document_importer braucht eine leere Instanz (beim ersten Start PAPERLESS_ADMIN_USER leer lassen –
# der Import bringt die Konten mit)
ent paperless.zip | dc exec -T paperless sh -c 'cat > /usr/src/paperless/export/paperless.zip'
dc exec -T paperless document_importer /usr/src/paperless/export/paperless.zip
dc exec -T paperless sh -c 'rm -rf /usr/src/paperless/export/*'
unset ID
```

Danach in EspoCRM unter Administration → Cache leeren. **paperless exportiert keine API-Tokens:** in paperless unter
Profil → API-Auth-Token ein neues Token erzeugen und in EspoCRM unter Administration → Integrationen → paperless-ngx
eintragen (der Probelauf hinterlegt stattdessen das gesicherte Token neu).

## Mac-App (Machbarkeitsstand)

`app-swiftui/` bündelt CRM und paperless in einem Fenster mit Reitern (ADR 0022); sie zeigt die Weboberflächen und
baut nichts nach. Bauen ohne Xcode (Command Line Tools genügen) und starten:

```bash
bash app-swiftui/bauen.sh      # baut und kopiert nach /Programme
open -a Betreuung
```

- **Tabs:** fest vorn, in derselben Reihenfolge wie das Menü des CRM: **Büro** (Startseite), **Posteingang**,
  **E-Mail**, **Betreute**, **Unterwegs**, **Kalender**, **Verzeichnis**, **Organisation**, **Vorlagen** und
  **Archiv** (paperless), mit ⌘1 bis ⌘9 und ⌘0 fürs Archiv. Die Reihenfolge folgt dem Arbeitstag: was hereinkommt,
  die Akten, Termine, Nachschlagen, das Seltene, zuletzt das Archiv. Ein Tab lädt
  erst, wenn du ihn zum ersten Mal öffnest. Die Tabs ersetzen in der App das Menü links im CRM; Suche, „+“,
  Benachrichtigungen und Benutzermenü oben bleiben.
- **Jede Seite hat ihren Tab:** Ein Link führt in den Tab, zu dem die Seite gehört, von wo aus auch immer. Vorgänge,
  Aufgaben, Kontaktnachweise, Dokumente, Institutionen und Kontakte gehören ins **Verzeichnis** (Listen wie „alle 13“
  öffnen dort den passenden Reiter), Vergütung, Registrierung, Vertretungen und Auswertungen in die **Organisation**,
  die Vorlagen in die **Vorlagen**, E-Mails in **E-Mail**. So bleibt jeder feste Tab bei seinem Thema.
- **Eigene Tabs:** jede betreute Person und jedes Dokument im Editor (ONLYOFFICE) öffnet sich als Fenstertab von
  macOS mit ihrem Namen (Leiste unter der Toolbar, sobald mehr als ein Tab offen ist); ist sie schon offen, wechselt
  die App dorthin. Tabs lassen sich wie in Safari in ein eigenes Fenster ziehen, zusammenführen und unter
  Fenster → „Alle Tabs anzeigen“ überblicken; „+“ öffnet einen Tab mit der Startseite. Oben stehen in jedem Fenster
  dieselben festen Tabs, ein Klick darauf holt das Hauptfenster nach vorn. Im Tab einer Person bleiben ihre Vorgänge,
  Aufgaben und Dokumente beim Weiterklicken in der Akte; Listen und Menüpunkte öffnen auch dort ihren Tab. Personen in
  „Unterwegs“ bleiben im Tab „Unterwegs“. Welche Seite wohin gehört, entscheidet das CRM (`betreuung:app-reiter`); im
  Browser ändert sich nichts.
- **Weitere Tabs:** ⌘-Klick öffnet einen Link dahinter, ⌘⇧-Klick vorn, ebenso per Rechtsklick „Link in neuem Tab
  öffnen“ und Seiten, die das CRM in einem neuen Fenster öffnet (z. B. das PDF). Ein Link ins jeweils andere System
  („In paperless öffnen“) öffnet den Tab „Archiv“ bzw. „Büro“. ⌘W schließt einen Fenstertab, ⌃⇥ und ⌃⇧⇥ wechseln
  die Fenstertabs, ⌘⇧] und ⌘⇧[ die festen Tabs. Die festen Tabs stehen in der Fenster-Toolbar, der Fenstertitel ist
  ausgeblendet; wird es eng, zeigen sie nur ihr Symbol. Das Anmeldefenster bleibt ein eigenes Fenster.
- **Nebeneinander** (Fenster → Nebeneinander, ⌥⌘N): der Tab vorn (eine Person, ein Dokument, ein Link) wird ein eigenes
  Fenster in der rechten Bildschirmhälfte, das Hauptfenster rückt in die linke – z. B. Dokument lesen und die Akte
  ausfüllen. Zurück in einen Tab: Fenster → „Alle Fenster zusammenführen“.
- **App-Icon:** das Symbol des CRM (`app-swiftui/Resources/AppIcon.svg`), `bauen.sh` erzeugt daraus `AppIcon.icns`
  ohne Xcode. Nach jedem Bau die App beenden und neu öffnen – erst dann läuft die neue Fassung.
- **Serveradressen** unter Betreuung → Einstellungen (⌘,), Standard `http://localhost:8090` und `http://localhost:8000`.
- **Anmeldung mit Passkey:** „Anmelden“ im CRM öffnet die Anmeldung bei Pocket ID im Systemfenster (dort gehen
  Passkeys, in eingebetteten Webansichten nicht); ebenso „Pocket ID“ auf der Anmeldeseite von paperless. Der Passkey
  muss in Safari bzw. dem Standardbrowser verfügbar sein. Für paperless steht dafür ein kleiner Vorschaltdienst
  (`paperless-zugang`, Caddy) auf Port 8000 vor paperless.
- Downloads landen im Download-Ordner, fremde Links öffnet der Standardbrowser.
- Fehlersuche: `/usr/bin/log stream --predicate 'subsystem == "de.betreuung.app"'` oder Konsole; Webinspektor über
  Safari → Entwickler.

## Deinstallieren

Unter **Administration → Erweiterungen → Betreuung → Deinstallieren**. Dabei verschwinden Felder, Formeln und Layouts aus der Oberfläche.

**Erhalten bleiben bewusst** die Datenbanktabellen, die Rollen und das Team. Nach einer erneuten Installation sind alle Datensätze samt Team-Zuordnung wieder da.

## Entwickeln

```
src/manifest.json                      Name, Version, Voraussetzungen
src/files/custom/Espo/Modules/Betreuung/
    Controllers/Betreuter.php
    Resources/metadata/…               Entität, Felder, Beziehungen, Formeln
    Resources/layouts/…                Detail- und Listenansichten
    Resources/i18n/de_DE, en_US        Bezeichnungen
    Tools/Paperless/                   API-Client, Personen-Tags
    Tools/Posteingang/                 Eingang (Liste, Vorschläge, Zuordnen), Auswahl, Schriftstücke, Zugriff
    Tools/Paperless/                   Client, Kennzeichen (Ablage-Tag, Vorgangsfeld), Tags, Korrespondenten, Ablage
    Api/, EntryPoints/, Hooks/         Endpunkte, PDF-Vorschau, Tag-Abgleich
src/files/client/custom/modules/betreuung/src/
                                       Posteingang-Seite, Panel Schriftstücke (JavaScript)
src/scripts/AfterInstall.php           Reihenfolge der Installationsschritte (Modules/Betreuung/Migration/, wiederholbar)
src/scripts/AfterUninstall.php         entfernt nur den Menüeintrag
    Tools/Fristen/                     Fristrechner, Webhook
build.sh                               erzeugt dist/betreuung-<version>.zip
tests/fristrechner-test.php            Tests der Fristberechnung: php tests/fristrechner-test.php
tests/dokumentdatum-test.php           Tests der Datumserkennung: php tests/dokumentdatum-test.php
tests/verguetung-test.php              Tests des Vergütungsrechners: php tests/verguetung-test.php
tests/docxmerge-test.php               Tests für Briefvorlagen und JWT: php tests/docxmerge-test.php
    Tools/Onlyoffice/                  Editor-Anbindung, Platzhalter in .docx, JWT
src/scripts/briefvorlage-standard.docx Standardbrief (erzeugt mit tools/briefvorlage-erzeugen.py)
    Tools/Verguetung/                  Vergütungsrechner (VBVG, § 1878 BGB), Abrechnungen
src/scripts/verguetungsantrag*.html    PDF-Vorlage „Vergütungsantrag“ (Text, Fußzeile)
tools/install-espocrm-macos.sh         EspoCRM-Testinstallation auf macOS
tools/install-dienste-macos.sh         paperless-ngx und ONLYOFFICE in Docker (Colima) auf macOS
tools/dienste/compose.yaml             die Dienste als Docker Compose (auch für Linux-Server)
tools/trennblatt-patcht.pdf            Trennblatt für Massenscans (Barcode PATCHT)
```

Vor jeder neuen Version die Versionsnummer in `src/manifest.json` erhöhen und `./build.sh` ausführen.
Installiert wird über die vorhandene Version (Upgrade). Dabei bleiben die Daten erhalten.

## Vergütung abrechnen

Grundlage ist das VBVG in der ab 1.1.2026 geltenden Fassung (BGBl. 2025 I Nr. 109) und für Ehrenamtliche
§ 1878 BGB. Monate, die vor dem 1.1.2026 begonnen haben, richten sich nach altem Recht (§ 19 VBVG) und werden
nicht berechnet.

**Einrichten**

1. Unter **Abrechnungsvorlagen** liegen fertige Vorlagen: Berufsbetreuer/in und Betreuungsverein jeweils in
   Stufe 1 und 2 (Beträge aus der Anlage zum VBVG) sowie die Aufwandspauschale für Ehrenamtliche (450 € im Jahr
   = 18 × 25 € nach § 22 JVEG). Ergänze in deiner Vorlage unter *Absender und Briefkopf* Name, Anschrift,
   Telefon und E-Mail, unter *Rechnungsangaben* Steuernummer (oder USt-IdNr.) und Bankverbindung, optional ein
   *Präfix Rechnungsnummer* (z. B. dein Kürzel) und unter *Zusatz im Antrag* z. B. die Feststellung deiner
   Vergütungsstufe durch das Amtsgericht. Arbeiten mehrere Betreuer im Büro, bekommt jede/r eine eigene Vorlage
   (Duplizieren).
2. Lege je betreuter Person einen Vorgang mit der Vorgangsart **Rechtliche Betreuung** an (nur einer je Person).
   Pflicht sind *Betreuung wirksam seit* (vorbelegt aus „Bestellt am“) und die *Abrechnungsvorlage*.
   Bei Übernahme einer laufenden Betreuung zusätzlich *Eigene Bestellung ab*: Die Dauer zählt ab dem
   Beginn der Betreuung, abgerechnet wird ab deiner Bestellung. *Betreuung/Amt endet am* bei Aufhebung,
   Entlassung oder Tod. Rechts am Vorgang stehen die Betreuungsdaten der Person; gepflegt werden sie nur dort.

**Abrechnen**

- Am Vorgang unter *Vergütungsabrechnungen* → **Nächste Abrechnung**. Das geht, sobald ein Zeitraum von drei
  Abrechnungsmonaten abgelaufen ist (§ 14 VBVG), bei Ehrenamtlichen nach jedem Betreuungsjahr.
- Abrechnungsmonate laufen ab Betreuungsbeginn, nicht nach Kalendermonaten: Beginn am 10.06. heißt Monate
  11.06.–10.07., 11.07.–10.08. usw. (§ 9 Abs. 2 VBVG, §§ 187, 188 BGB).
- Je Monat zählen **Aufenthalt und Vermögensstatus am Monatsende** (§ 9 Abs. 4 VBVG). Vorbelegt sind die
  aktuellen Angaben der Person (*Wohnform*, *Vergütung*); prüf und korrigier sie je Monat in der Tabelle.
  Seit 2026 zählt nur die **stationäre Einrichtung** als stationär, eine ambulant betreute Wohnform ist
  „andere Wohnform“.
- Beginnt oder endet dein Amt innerhalb eines Monats, wird nach Tagen geteilt (Monat = 30 Tage, § 191 BGB).
- Gesamtbetrag, Anteil Staatskasse (mittellos) und Anteil betreute Person werden beim Speichern berechnet.
  Mit Status **Beantragt** ist die Abrechnung festgeschrieben; spätere Änderungen an Vorlage oder Person
  ändern sie nicht mehr.
- **Rechnung (§ 14 Abs. 4 UStG):** Beim Wechsel auf *Beantragt* bekommt die Abrechnung Rechnungsdatum und eine
  fortlaufende Rechnungsnummer je Präfix und Jahr (z. B. PK-2026-0001). Vorher wird geprüft, ob Absender,
  Steuernummer und die Anschrift der betreuten Person (Leistungsempfänger) vorhanden sind. Das PDF enthält
  Briefkopf, Leistungsempfänger, Art und Zeitraum der Leistung, Entgelt und den Hinweis auf die Steuerbefreiung
  nach § 4 Nr. 16 Satz 1 Buchst. k UStG; die Fußzeile Steuernummer und Bankverbindung. Im Entwurf steht statt der
  Nummer „ENTWURF“. Ehrenamtliche stellen keine Rechnung; dort entfällt die Nummer.
- PDF: oben rechts **Drucken als PDF**, Vorlage *Vergütungsantrag (Betreuung)*. Wortlaut und Gestaltung passt du
  unter **Administration → PDF-Vorlagen** an. Eine angepasste PDF-Vorlage überschreiben spätere Updates nicht.

**Fristen.** Ein täglicher Job (6:30 Uhr) legt für jeden abgelaufenen, nicht abgerechneten Zeitraum eine Aufgabe
*Vergütung abrechnen …* (Aufgabenart *Vergütungsantrag*) am Vorgang an. Die Aufgabe nennt das Datum, an dem der
Anspruch erlischt (15 Monate nach Monatsende, § 15 Abs. 3 VBVG; bei Ehrenamtlichen 30.06. des Folgejahres,
§ 1878 Abs. 4 BGB). Zwei Monate vorher wird sie dringend. Wird die Abrechnung beantragt, ist die Aufgabe erledigt.

**Zahlung.** Mit Status *Festgesetzt* (Datum unter *Festgesetzt am*) entsteht am Vorgang die Aufgabe
*Zahlungseingang prüfen* sechs Wochen später. Setzt du die Abrechnung auf *Bezahlt* oder *Abgelehnt*, ist sie erledigt.

**Ändert sich das Gesetz:** neue Vorlage mit neuen Beträgen und *Gültig ab* anlegen, bei der alten *Gültig bis*
setzen und am Vorgang die neue Vorlage wählen. Bereits beantragte Abrechnungen bleiben unverändert.

Die Berechnung ersetzt nicht die eigene Prüfung. Maßgeblich ist, was das Betreuungsgericht festsetzt.

### Export für die Buchhaltung

In der Liste **Vergütungsabrechnungen** lädt **Export für die Buchhaltung** eine CSV-Datei (Semikolon, Dezimalkomma,
UTF-8 – öffnet direkt in Excel oder LibreOffice) für einen Zeitraum:

- **Übersicht der Vergütungsabrechnungen:** je Abrechnung Rechnungsnummer, Antrag, Festsetzung, Zahlung, Status, Person,
  Aktenzeichen, Abrechnungszeitraum, Art, Kostenträger und Beträge (gesamt, Staatskasse, betreute Person); Zeitraum
  wahlweise nach Antrag, Festsetzung oder Zahlungseingang.
- **Zahlungseingänge (Buchungsliste):** bezahlte Abrechnungen nach Zahlungsdatum, je Kostenträger eine Buchung mit
  Datum, Belegnummer, Buchungstext, Betrag, Konto und Gegenkonto. Die Konten trägst du einmal in `data/config.php` ein,
  passend zu deinem Kontenrahmen, z. B. `'betreuungBuchhaltung' => ['kontoBank' => '1200', 'kontoErloese' => '8100']`;
  ohne Eintrag bleiben die Spalten leer.

## Dokumente, Adressbuch und paperless

**Ein Dokument** in EspoCRM hat immer: betreute Person(en), **Absender**, **Empfänger** (jeweils Institution, Kontakt,
betreute Person oder Benutzer), **Richtung** (Eingang, Ausgang, Intern), Dokumentdatum und optional einen **Vorgang**.
Es erscheint an der Person und am Vorgang unter *Dokumente*.

- **Scans:** Beim Zuordnen im Posteingang entsteht das Dokument automatisch (Richtung Eingang, Absender aus dem
  Adressbuch, Empfänger du oder die betreute Person). Die Datei bleibt in paperless; am Dokument öffnet das Feld
  *paperless* die PDF-Vorschau, **In paperless öffnen** (Knopf neben *Bearbeiten* bzw. Link im Feld und in der Liste)
  die Detailansicht in paperless mit Notizen, Fassungen und Verlauf.
- **Briefe:** *Neues Dokument* mit Briefvorlage legt ein Dokument (Ausgang) mit Absender, Empfänger und Vorgang an; daraus füllt
  der Standardbrief Briefkopf und Anschrift.
- **In paperless ablegen** (Knopf am Dokument neben *Bearbeiten*): Office-Dateien werden über ONLYOFFICE in PDF umgewandelt und mit
  Personen-Tag, Korrespondent (bei Eingang der Absender, sonst der Empfänger), Vorgang und Datum in paperless
  abgelegt. Das Tag *EspoCRM-Ablage* sorgt dafür, dass das Dokument nicht im Posteingang erscheint und keine
  Widerspruchsfrist auslöst. Abgelegt wird bewusst per Knopf, damit Entwürfe nicht im Archiv landen.
- **Neue Fassungen:** Liegt ein Dokument schon in paperless, wird jede in ONLYOFFICE geänderte Datei beim Schließen
  des Editors (wenn alle Bearbeitenden ihn verlassen haben) als neue **Fassung** desselben paperless-Dokuments
  abgelegt, beschriftet mit Datum, Uhrzeit und Bearbeiter (paperless 3: Dokumentfassungen). Zwischenspeichern
  erzeugt keine Fassung. Ist die Datei in EspoCRM neuer als in paperless, zeigt das Feld *paperless* einen Hinweis
  und **In paperless ablegen** legt die Fassung von Hand nach.

**Adressbuch: Organisation, Einheit, Ansprechpartner, Privatperson**

| Was | In EspoCRM | Beispiel |
|---|---|---|
| Organisation | Institution | Jobcenter Kreis Steinfurt |
| Organisationseinheit | Institution mit *Gehört zu* | Geschäftsstelle Rheine (gehört zu Jobcenter Kreis Steinfurt) |
| Ansprechpartner/in | Kontakt **mit** Institution (Funktion, Durchwahl) | Frau Schulz, Leistungsabteilung |
| Privatperson | Kontakt **ohne** Institution, mit *Rolle* | Tochter, privater Vermieter |

Absender und Empfänger eines Schreibens sind Institution bzw. Einheit oder Privatperson; wer zuständig ist oder
unterschrieben hat, steht als *Ansprechpartner/in* am Dokument. Briefe an Ansprechpartner gehen an die Anschrift der
Institution mit „z. Hd.“.

**Adressbuch = Korrespondenten.** Institutionen, Einheiten (Name immer mit Organisation dahinter, z. B. „Geschäftsstelle Musterstadt (Jobcenter Kreis Musterland)“; zieht beim Umbenennen oder Wechsel der Organisation automatisch nach, im Brief steht die Organisation über der Einheit) und Privatpersonen haben in
paperless je einen Korrespondenten; Ansprechpartner laufen über ihre Institution (bekommt ein Kontakt eine
Institution, wird ein früherer eigener Korrespondent mit dem der Institution zusammengeführt). Neue oder umbenannte
Einträge werden automatisch übertragen. Im Posteingang wählst du den Absender aus dem Adressbuch, bei Institutionen
optional den Ansprechpartner; mit **+** legst du beides direkt an. paperless lernt aus den Zuordnungen und schlägt
den Absender bei neuen Scans vor.

**Wo was erscheint:** Organisationseinheiten und Ansprechpartner stehen nur in der Maske der Institution, in zwei
getrennten Panels *Organisationseinheiten* und *Ansprechpartner* (an der Organisation auch die Ansprechpartner ihrer
Einheiten, mit Spalte *Einheit*; **+** legt einen neuen an). An der betreuten Person zeigt *Institutionen* die
Organisationen, *Personen* die Privatpersonen – automatisch aus Absender, Empfänger und Ansprechpartner ihrer
Dokumente sowie Institution und Personen ihrer Vorgänge (Post von einer Einheit oder einem Ansprechpartner verknüpft
die Organisation). Am Vorgang steht als Institution die Organisation, als Kontakte nur Privatpersonen.
**Das Betreuungsverfahren ist der Vorgang „Rechtliche Betreuung“**, das Gericht seine Institution: Das Feld
*Betreuungsgericht* an der Person (genaue Stelle, z. B. die Einheit „Betreuungsgericht (Amtsgericht Musterstadt)“, für
Vergütungsantrag und Briefe) und die Institution des Vorgangs gleichen sich automatisch ab. Am Amtsgericht zeigen
*Vorgänge* (mit Spalte *Betreute Person*) und *Betreute Personen* alle Verfahren dort – Betreuungsverfahren wie
z. B. Strafverfahren als eigene Vorgänge. Die Listen *Institutionen* und *Kontakte* zeigen standardmäßig Organisationen bzw.
Privatpersonen; die Filter *Organisationseinheiten* bzw. *Ansprechpartner* zeigen den Rest. Als Absender im
Posteingang und als Empfänger von Briefen bleiben Einheiten und Ansprechpartner wählbar.
An jeder Institution und jedem Kontakt zeigen die Panels *Vorgänge*, *Aufgaben* und *Dokumente*, woran sie beteiligt
sind – eine Organisation mit ihren Einheiten und Ansprechpartnern: Dokumente als Absender, Empfänger oder
Ansprechpartner (mit Rolle), Vorgänge als Institution bzw. Kontakt oder über diese Dokumente (Spalte *über*),
Aufgaben direkt oder an diesen Vorgängen (offene nach Fälligkeit, erledigte über das Panel-Menü).

**Panels anordnen** (Menü ▾ an betreuter Person, Vorgang, Institution und Kontakt): Haupt- und Seitenspalte frei belegen –
Reihenfolge mit Pfeilen, Panels in die andere Spalte verschieben (z. B. *Offene Aufgaben* nach rechts, *Aufgaben*
nach unten), per Häkchen ausblenden. Gilt nur für dich, für alle Einträge des Bereichs, auf allen Geräten
(gespeichert in deinen Einstellungen). *Zurücksetzen* stellt die Anordnung des Büros wieder her, die ein Admin im
Layout-Manager festlegt. Das Panel mit Zuständigkeit und Teams bleibt oben in der Seitenspalte.

**Vorgangsvorschlag im Posteingang** (★, solange du die Vorgang-Auswahl nicht änderst):
1. der Vorgang, dem zuletzt Post von diesem Absender (oder seiner Organisation) für die Person zugeordnet wurde,
2. ein offener Vorgang der Person mit dieser Institution bzw. Organisation (Feld *Firma* am Vorgang),
3. ein offener Vorgang, in dem der Ansprechpartner als Kontakt eingetragen ist.

Ein im Posteingang neu angelegter Vorgang bekommt Absender-Institution und Ansprechpartner, damit die Vorschläge
mit der Zeit treffsicherer werden.
**Mit paperless abgleichen** (Posteingang, Admin) gleicht Personen-Tags und Adressbuch ab und übernimmt
Korrespondenten, die es nur in paperless gibt, als Institution.

## Briefe und ONLYOFFICE

**Platzhalter finden:** Im Briefdialog (Menü ▾ → *Platzhalter anzeigen*) und auf der Seite **Vorlagen** (Knopf
*Platzhalter*, Beispielperson wählen) stehen alle Platzhalter mit dem Wert der Person, nach Gruppen und durchsuchbar
(„rolle haus“, „ziele“, „geburt“); Klick kopiert den Platzhalter. Listen zeigen die Felder einer Tabellenzeile.

**PDF-Formulare:** Unter *Vorlagen → Formulare* lädst du ein ausfüllbares PDF hoch (Antrag, Länderformular). Beim
Speichern stehen alle Formularfelder als Zeilen in der **Feldzuordnung** – je Zeile `PDF-Feld = Wert` mit Platzhaltern
wie in Word-Vorlagen, z. B. `Name = {{betreuter.nachname}}, {{betreuter.vorname}}`; Kästchen sind an, wenn der Wert
nicht leer oder „nein“ ist (`{{#wenn betreuter.einwilligungsvorbehalt}}ja{{/wenn}}`), Optionsfelder und Auswahllisten
nehmen einen der genannten Werte; Hinweiszeilen mit `#` nennen Beschreibung und Optionen. Im Briefdialog stehen die
Formulare neben den Briefvorlagen („Formular: …“): Das PDF wird aus der Akte vorbefüllt, als Dokument der Person
abgelegt und öffnet sich in ONLYOFFICE zum Weiterausfüllen. Braucht qpdf auf dem Server (siehe Installieren).

**Absenderprofile (Briefkopf und Logo):** Unter *Vorlagen → Absenderprofile* legst du Profile an, z. B. „Büro“, je
Betreuer:in oder „Betreuungsverein“: Absender (Name, Zusatz, Organisation, Anschrift, Telefon, E-Mail, Internet),
Bankverbindung, Fußzeilentext, **Logo** (PNG/JPG) und **Briefkopf** (Word-Datei). Im Briefdialog wählst du das
*Absenderprofil* (vorgewählt: dein Standardprofil; ohne zugeordnete Benutzer gilt ein Profil für alle). Beim Erstellen
ersetzen die Kopf- und Fußzeilen des Briefkopfs (mit Bildern, auch „Erste Seite anders“) die der Briefvorlage; ihre
Platzhalter werden gefüllt. `{{absender.logo}}` in Vorlage oder Briefkopf wird zum Logo (höchstens 2 cm hoch).
Platzhalter aus dem Profil: `{{absender.name}}`, `…zusatz`, `…strasse`, `…plzOrt`, `…telefonZeile`, `…email`,
`{{absender.organisation}}`, `{{absender.web}}`, `{{absender.bank}}`, `{{absender.fusszeile}}`, `{{absender.profil}}`
(Name und Anschrift nur, wenn du selbst Absender bist).

**Rückfragen vor dem Brief:** An einer Briefvorlage legst du im Feld *Rückfragen* Fragen fest, je Zeile
`name | Frage | Typ` mit Typ `text`, `datum`, `janein` oder `auswahl: Erstantrag, Weiterbewilligung`; in der Word-Datei
steht `{{frage.name}}`. Auch ohne Zeile wird jedes `{{frage.…}}` der Vorlage als Textfrage gestellt. Im Briefdialog
erscheinen die Fragen unter der Vorlage, vorbelegt mit den letzten Antworten für diese Person; Datum kommt deutsch,
ja/nein als „ja“/„nein“ – zusammen mit `{{#wenn frage.eilig}}` lassen sich ganze Absätze steuern.

**Bedingte Textbausteine:** `{{#wenn betreuter.einwilligungsvorbehalt}} … {{/wenn}}` druckt den Text nur, wenn der Wert
nicht leer, nicht „nein“ und nicht „0“ ist; `{{#wennnicht …}} … {{/wennnicht}}` umgekehrt; `{{sonst}}` gibt die
Alternative. Vergleiche: `{{#wenn betreuter.pflegegrad >= 3}}`, `{{#wenn betreuter.verguetung = "Mittellos
(Staatskasse)"}}` (=, !=, <, >, <=, >=; Beträge auch im deutschen Format). Stehen die Marken allein in einem Absatz,
entfallen ganze Absätze ohne Leerzeilen; in Tabellenzeilen einer Liste gilt die Bedingung je Eintrag
(`{{#wenn angaben.diagnose.notfall}}`). Ein unvollständiger Block bleibt sichtbar stehen, damit er auffällt.

[ONLYOFFICE Docs](https://github.com/ONLYOFFICE/DocumentServer) Community Edition ist kostenlos (AGPL-3.0),
läuft auf dem eigenen Rechner oder Server und erlaubt bis zu 20 gleichzeitige Verbindungen.

**Einrichten (Mac)**

1. `bash tools/install-dienste-macos.sh` startet ONLYOFFICE zusammen mit paperless (siehe unten) auf
   http://localhost:8091 (nur lokal erreichbar) und gibt die Einstellungen aus.
2. In EspoCRM unter **Administration → Integrationen → ONLYOFFICE**: *Aktiv*, *Adresse des Document Servers*
   `http://localhost:8091`, *JWT-Geheimnis* aus der Ausgabe, *EspoCRM-Adresse für ONLYOFFICE*
   `http://host.docker.internal:8090`.

Auf einem Server läuft dieselbe Compose-Datei (`tools/dienste/compose.yaml`); die Adressen sind dann die
öffentlichen Adressen von Document Server und EspoCRM, am besten mit HTTPS.

**Neues Dokument** an der betreuten Person oder am Vorgang im Menü **▾**, oder in der Liste *Dokumente* oben (dort
wählst du die Person im Formular): Vorlage, Titel, Absender und Empfänger wählen.

- *Leeres Textdokument* (Voreinstellung): leeres Word-Dokument (A4), Empfänger „Ich (intern)“ – für Aktennotizen und
  Berichte, Richtung *Intern*.
- *Briefvorlage* (z. B. Standardbrief): Platzhalter werden gefüllt, Empfänger springt aufs Gericht, solange du ihn
  nicht selbst geändert hast. Zur Wahl stehen betreute Person, Gericht, verknüpfte Institutionen und
  Personen (am Vorgang auch dessen Institution und Kontakte).

Das Dokument entsteht bei der Person und öffnet sich in ONLYOFFICE. Gespeichert wird automatisch; jede Speicherung
hängt eine neue Fassung an das Dokument. Vorhandene Word-, Excel- und PowerPoint-Dateien öffnest du am Dokument mit
**In ONLYOFFICE bearbeiten** (Knopf neben *Bearbeiten*; andere Formate nur zum Ansehen).

**PDFs ausfüllen und kommentieren**: Jedes PDF – auch ein Antrag oder Bescheid aus dem Posteingang – öffnest du am
Dokument oder im Archiv mit **Im Editor öffnen**. Dort füllst du Formularfelder aus, markierst, kommentierst, zeichnest
oder setzt Textfelder (Reiter *Kommentar*, *PDF bearbeiten*). Beim Speichern entsteht in paperless eine neue Fassung;
das Original bleibt als erste Fassung erhalten (Archiv → *Fassungen*). Eine digitale Signatur im Original gilt nur für
diese erste Fassung.

**Briefvorlagen** sind Word-Dateien mit Platzhaltern in doppelten geschweiften Klammern. Mitgeliefert ist ein
Standardbrief nach DIN 5008. Eigene Vorlagen: in Word gestalten (Briefkopf, Logo, Fußzeile) und unter
**Briefvorlagen** hochladen. Verfügbare Platzhalter:

| Platzhalter | Inhalt |
|---|---|
| `{{datum}}`, `{{betreff}}` | heutiges Datum, Betreff aus dem Formular |
| `{{empfaenger.name}}`, `{{empfaenger.anschrift}}` | gewählter Empfänger (Anschrift mehrzeilig) |
| `{{betreuter.name}}`, `.vorname`, `.nachname`, `.geburtsdatum`, `.anschrift`, `.aktenzeichen` | betreute Person |
| `{{gericht.name}}`, `{{gericht.anschrift}}` | Betreuungsgericht der Person |
| `{{absender.name}}`, `.zusatz`, `.strasse`, `.plzOrt`, `.ort`, `.telefon`, `.telefonZeile` („Tel. …“ oder leer), `.email` | aus der Abrechnungsvorlage des Vorgangs „Rechtliche Betreuung“, sonst vom Benutzer |
| `{{vorgang.name}}`, `{{vorgang.vorgangsart}}` | Vorgang, wenn der Brief am Vorgang geschrieben wird |
| `{{benutzer.name}}`, `.email`, `.telefon` | angemeldeter Benutzer |

Unbekannte Platzhalter bleiben im Brief stehen, damit sie auffallen.

## Posteingang mit paperless-ngx

paperless-ngx bleibt das Dokumentenarchiv mit Texterkennung, EspoCRM bleibt die Akte. Der **Posteingang**
in EspoCRM zeigt alle Dokumente, die in paperless das Posteingangs-Tag tragen, und lässt sie dich nacheinander abarbeiten:

- **Vorschau:** Links steht die Liste, in der Mitte die PDF und rechts das Formular.
- **Personenvorschlag:** paperless schlägt die Person vor, erkennbar an ★. Die Erkennung läuft über Aktenzeichen oder Namen im Text.
- **Suchfelder:** Alle Auswahlfelder (Person, Absender, Dokumenttyp, Ansprechpartner, Empfänger, Vorgang, Vorgangs- und Aufgabenart; ebenso in „Neues Dokument“) sind Textfelder: tippen, die passenden Einträge erscheinen darunter (jedes Wort muss vorkommen, Umlaute egal), Auswahl per Klick oder Pfeiltasten und Enter, Escape verwirft. Empfänger kann neben „an mich“ und „an die betreute Person“ jeder Eintrag des Adressbuchs sein.
- **Formular:** Absender, Dokumenttyp, Dokumentdatum und Titel. Den **Absender** liest der Posteingang aus dem Briefkopf: zuerst unter den Institutionen und Personen der erkannten Person und ihrer Vorgänge, sonst im ganzen Adressbuch (nennt der Brief auch eine Organisationseinheit, wird sie gewählt); erst ohne Treffer gilt der Vorschlag von paperless. Namen betreuter Personen und des Büros (Benutzer, Absender der Abrechnungsvorlagen) zählen dabei nicht als Absender (Angehörige gleichen Namens, Betreuer in der Anschrift). Heißt eine betreute Person wie das Büro, erkennt paperless sie nur über ihr Aktenzeichen. Erkennt paperless mehrere Personen (z. B. gleichnamige), entscheidet ein Aktenzeichen im Text. Gleichnamige Personen ohne Aktenzeichen bekommen in paperless getrennte Tags („Mustermann, Max (2)“). Aus Person und Absender wird der **Vorgang vorausgewählt** (★). Fehlt ein Absender oder Dokumenttyp, legst du ihn mit **+** direkt in paperless an. Optional legst du einen **neuen Vorgang** an oder wählst einen **bestehenden**, und optional eine **Aufgabe** mit Aufgabenart und Frist. Für Widerspruchsfristen gibt es Vorschläge aus dem Datum im Schreiben plus einen Monat.
- **Dokumentdatum:** wird aus dem Text gelesen. Vorrang haben „Datum: …“ und „Ort, den …“; Geburtsdaten, Bezüge wie „Ihr Schreiben vom …“ und künftige Daten zählen nicht. Ohne Treffer gilt das Datum aus paperless. Änderst du das Datum, wird die Widerspruchsfrist neu berechnet. Eine beim Einlesen schon angelegte Frist bleibt stehen; weicht sie ab, erscheint ein Hinweis mit dem neuen Fristende zum Anklicken.
- **Titelvorschlag:** Der Titel entsteht aus Dokumenttyp, Absender, Angelegenheit des Vorgangs und Datum, z. B. „Beitragsrechnung HUK-Coburg – Haftpflichtversicherung vom 12.11.2026“. Ein neuer Vorgang beginnt mit dem Absender, dahinter tippst du die Angelegenheit, z. B. „HUK-Coburg – Haftpflichtversicherung“. Wechselst du den Absender, wird nur der vordere Teil ersetzt. Sobald du ein Feld selbst änderst, bleibt es so; „Vorschlag übernehmen“ setzt den Titel zurück.
- **Angelegenheiten:** Wählst du einen bestehenden oder neuen Vorgang, wird das Schriftstück dort abgelegt und erscheint im Panel *Schriftstücke* des Vorgangs, weiterhin auch bei der Person. paperless merkt sich das im Dokumentfeld *EspoCRM-Vorgang*, das beim ersten Mal angelegt wird. Fehlt eine Vorgangsart oder Aufgabenart, legst du sie mit **+** für alle an. Umbenennen oder löschen kann sie nur ein Admin im Entity Manager (Vorgang → Vorgangsart bzw. Aufgabe → Aufgabenart); ab der ersten Ergänzung gilt die eigene Liste, auch bei späteren Updates.
- **Zuordnen & weiter** (Strg/Cmd + Enter) setzt in paperless das Tag der Person und nimmt das Dokument aus dem Posteingang. In EspoCRM entstehen dabei Vorgang und Frist im Team der Person, dazu ein Eintrag im Verlauf mit Link zum Dokument. Danach öffnet sich das nächste Dokument.

### Einrichten

1. **paperless-ngx und ONLYOFFICE starten** auf dem Mac mit `bash tools/install-dienste-macos.sh`. Das Skript installiert
   über Homebrew [Colima](https://github.com/abiosoft/colima) (Docker ohne Docker Desktop) und startet paperless-ngx mit
   PostgreSQL und Redis, Tika und Gotenberg (für Office-Dateien und E-Mails) sowie ONLYOFFICE als Docker Compose
   (`tools/dienste/compose.yaml`). Admin-Konto, API-Token und
   alle Einstellungen gibt es am Ende aus; die Zugangsdaten liegen in `~/Library/Application Support/Betreuung/dienste.env`.
   Weitere Aufrufe: `--status`, `--stop`, `--start`, `--uninstall`.
2. **Verbindung herstellen:** In EspoCRM unter **Administration → Integrationen → paperless-ngx** auf *Aktiv* setzen und die
   ausgegebenen Werte eintragen: Adresse `http://127.0.0.1:8000`, API-Token, Adresse für Links `http://localhost:8000`,
   EspoCRM-Adresse für paperless `http://host.docker.internal:8090`.
3. **Fristen-Webhook:** Im **Posteingang** als Admin **Fristen-Webhook einrichten** klicken.
4. **Personen-Tags anlegen:** Im **Posteingang** als Admin einmal auf **Personen-Tags abgleichen** klicken. Neue oder geänderte Personen werden danach automatisch abgeglichen.
5. **Rechte:** Die Rollen *Betreuer/in* und *Büro/Verwaltung* sehen den Posteingang, *Nur lesen* nicht. Gesteuert wird das über den Schalter *Posteingang* in der Rolle.

**Office-Dateien und E-Mails** (seit Dezember 2026): paperless nimmt neben PDFs und Bildern auch DOCX, XLSX, ODT, PPTX und
E-Mails (EML) an, im Eingangsordner wie im Posteingang. Tika liest den Text für die Suche, Gotenberg erzeugt die
PDF-Fassung fürs Archiv und für die Vorschau; die Originaldatei bleibt erhalten. E-Mails wandelt Gotenberg ohne externe
Inhalte und ohne JavaScript um, also ohne Zählpixel. Bestehende Installationen übernehmen die zwei zusätzlichen
Container mit `bash tools/install-dienste-macos.sh --start`. Das startet paperless einmal neu.

### Widerspruchsfristen automatisch beim Einlesen

Bescheide sollen nicht erst dann eine Frist bekommen, wenn jemand den Posteingang abarbeitet. Deshalb gilt ab Version 1.3:
Sobald paperless ein Dokument mit **Rechtsbehelfsbelehrung** einliest, ruft ein paperless-Workflow EspoCRM auf. EspoCRM legt dann sofort eine Aufgabe **„Widerspruchsfrist prüfen“** an.

**So wird die Frist berechnet:**

| Schritt | Regel |
|---|---|
| Bekanntgabe | 4. Tag nach dem Bescheiddatum (§ 37 Abs. 2 SGB X). Als Tag der Aufgabe zur Post wird das Bescheiddatum angenommen. |
| Fristende | 1 Monat ab Bekanntgabe (§ 84 Abs. 1 SGG). Ende am Tag gleicher Zahl, fehlt dieser Tag im Monat, am Monatsende (§ 64 Abs. 2 SGG). |
| Wochenende/Feiertag | Fällt das Ende auf Samstag, Sonntag oder einen bundesweiten Feiertag, verschiebt es sich auf den nächsten Werktag (§ 64 Abs. 3 SGG). |
| Vorfrist | 7 Tage vor Fristende. Im Kalender ist sie als Beginn der Aufgabe eingetragen. |

**Grenzen der Berechnung, deshalb heißt die Aufgabe „prüfen“:**
- **Landesfeiertage** werden nicht berücksichtigt. Die berechnete Frist liegt dadurch höchstens früher als die echte, nie später.
- **Bekanntgabe am Wochenende:** Fällt der vierte Tag auf ein Wochenende, wird er nicht verschoben. Auch das ergibt im Zweifel die frühere, also sicherere Frist.
- Ein **abweichender Zugang**, eine **Zustellung** oder eine **Bekanntgabe im Ausland** (dort beträgt die Frist drei Monate) erkennt die Berechnung nicht. Dasselbe gilt für Belehrungen, die etwas anderes verlangen, etwa **Klage statt Widerspruch**.
- Die Berechnung passt zum Sozialrecht (SGG, SGB X). Für andere Verfahren, etwa nach VwGO, im Einzelfall prüfen.

**Zuständigkeit:**
- Ordnet paperless den Bescheid eindeutig einer betreuten Person zu (über deren Tag), hängt die Aufgabe an der Person. Sie liegt dann bei deren Betreuer/in, im Team der Person.
- Erkennt paperless keine Person, entsteht die Aufgabe ohne Team. Dann sehen sie nur **Büro/Verwaltung** und Admins. Mindestens eine Person mit dieser Rolle muss solche Aufgaben im Blick haben.

**Im Posteingang:**
- Dokumente mit automatischer Frist tragen in der Liste ein Uhr-Symbol.
- Beim Öffnen ist die Frist vorbefüllt. **Zuordnen** bestätigt sie, gegebenenfalls korrigiert, und hängt sie an Person und Vorgang. Dabei entsteht keine zweite Aufgabe.
- Entfernst du das Häkchen bei **Frist anlegen**, wird die automatische Aufgabe *abgebrochen* und mit einem Vermerk versehen.
- Die Datumsvorschläge im Formular nutzen dieselbe Berechnung.

**Einrichten**, einmalig als Admin:
1. Unter Administration → Integrationen → paperless-ngx die **EspoCRM-Adresse für paperless** prüfen, zum Beispiel `http://localhost:8090`. Ist sie leer, gilt die Site-URL.
2. Im **Posteingang** auf **Fristen-Webhook einrichten** klicken. Das legt in paperless den Workflow *EspoCRM: Widerspruchsfristen* samt geheimem Schlüssel an.
   Erneutes Klicken ersetzt den Workflow. Die Erkennungsregel lässt sich in paperless unter *Workflows* anpassen.

**Sicherheitsnetz:** paperless wiederholt einen Webhook nur, wenn EspoCRM mit einem Fehler antwortet. War EspoCRM gar nicht erreichbar, etwa direkt nach einem Neustart, versucht paperless es nicht erneut.
Deshalb prüft der geplante Job **„Betreuung: Widerspruchsfristen nachholen“** alle 15 Minuten die Posteingangs-Dokumente der letzten 60 Tage mit derselben Regel und legt fehlende Fristen nach. Solche Fristen tragen in der Beschreibung den Vermerk „Abgleich, Webhook war nicht angekommen“.
Voraussetzung ist der **Cron** von EspoCRM. Läuft er nicht, fehlt das Sicherheitsnetz.

Der Webhook überträgt nur die Dokumentnummer. Alles Weitere liest EspoCRM selbst über die paperless-API.
Ohne den geheimen Schlüssel lehnt EspoCRM jeden Aufruf ab, und ein doppelter Aufruf erzeugt keine zweite Aufgabe.

### Offene Aufgaben an der betreuten Person

Das Panel **Offene Aufgaben** steht ganz oben unter der Detailansicht der Person. Es zeigt alle offenen Aufgaben, die direkt an der Person hängen, **und** alle, die an einem ihrer **Vorgänge** hängen. Das eingebaute Aufgaben-Panel von EspoCRM zeigt nur die direkten.

- **Sortierung:** nach Fälligkeit, ohne Datum ans Ende.
- **Farben:** Überfälliges steht **rot**, alles in den nächsten 7 Tagen **orange**. Eine laufende Vorfrist wird angezeigt.
- **✓** hakt eine Aufgabe ab. Bei Jahresbericht und Rechnungslegung entsteht dabei wie gewohnt die Folgefrist.
- **Rechte:** Die Rolle *Nur lesen* sieht die Fristen, kann aber nichts abhaken. Aufgaben, die jemand nicht lesen darf, werden nur gezählt, nicht gezeigt.

### Dokumente an der betreuten Person

Der Reiter **Dokumente** der betreuten Person zeigt ihre Dokumente wie die Seite Dokumente, nur für diese Person:
Spalten Name, Dokumenttyp, Richtung, Absender, Empfänger, Dokumentdatum und paperless, darunter eine Filterzeile je
Spalte, 20 Einträge je Seite.

- **Volltextsuche** im erkannten Text, nur in den Dokumenten dieser Person: Die Liste zeigt dann nur die passenden
  Dokumente, was nur in paperless liegt, steht darüber (Lupe oder Enter, „×“ zeigt wieder alle).
- **Nur in paperless:** Trägt ein Dokument in paperless das Tag der Person, hat aber noch keinen Eintrag im CRM (etwa
  noch im Posteingang), nennt ein Hinweis über der Liste es mit Link zur Vorschau.
- Das frühere Panel *Schriftstücke* ist darin aufgegangen. Am **Vorgang** zeigt der Reiter *Dokumente* dieselbe Liste
  für die Dokumente des Vorgangs.

**Wer was sehen darf:** Das Panel und die PDF-Vorschau folgen den Team-Rechten der Person. Die Rolle *Nur lesen* sieht die Schriftstücke ihres Teams, den Posteingang aber nicht. Noch nicht zugeordnete Dokumente im Posteingang sieht jede Person mit Posteingangs-Recht. Hat paperless ein Dokument schon einer Person zugeordnet, sehen es nur Mitarbeitende, die diese Person auch sehen dürfen.

**Datenschutz:** Die Team-Rechte gelten nur in EspoCRM. In paperless sieht jedes Konto alle Dokumente ohne Besitzer.
Gib deshalb paperless-Konten nur an Personen, die alle Schriftstücke sehen dürfen, oder richte dort Besitzer und Berechtigungen ein.

Die PDF-Vorschau braucht einen Browser mit PDF-Anzeige. Safari, Chrome und Firefox können das.

### Scannen direkt in den Posteingang (NAPS2)

Ein Browser kann Scanner nicht selbst ansprechen. Am einfachsten scannst du mit **NAPS2** (kostenlos, Open Source)
direkt in den Eingangsordner von paperless – von dort kommen die Seiten nach der Texterkennung in den Posteingang:

1. Installieren: `brew install --cask naps2` (oder von naps2.com).
2. In NAPS2 **Profile → Neu**: Name „In den Posteingang“, Scanner wählen (auf dem Mac über Apples Scannertreiber bzw.
   AirScan/eSCL, unter Windows TWAIN oder WIA), 300 dpi, Graustufen, Papierquelle Einzug oder Glas.
3. Im Profil **Automatisch speichern** einschalten: Ordner `~/Betreuung-Dienste/paperless-eingang`, Dateiname
   `$(YYYY)-$(MM)-$(DD)_$(hh)$(mm)$(ss).pdf`, Dateityp PDF. Texterkennung in NAPS2 aus lassen – die macht paperless.
4. Scannen mit diesem Profil: Ein Knopfdruck, und das PDF erscheint nach ca. einer Minute im **Posteingang**.

Mehrere Schreiben in einem Stapel trennst du mit Trennblättern (siehe Massenscans unten).

### Massenscans

- **Massenscans:** Lege alle Scans in `~/Betreuung-Dienste/paperless-eingang` ab, auch in Unterordnern. paperless liest sie ein, erkennt den Text und versieht jedes Dokument mit dem Tag „Posteingang“.
- **Stapel trennen:** Druck `tools/trennblatt-patcht.pdf` aus und leg es zwischen die Schreiben. paperless teilt den Stapel an dieser Stelle und entfernt das Trennblatt.

Bei Problemen helfen die Logs: `docker compose -f tools/dienste/compose.yaml logs paperless` (bzw. `onlyoffice`).

**Umstieg von der früheren Installation ohne Docker:** `bash tools/install-paperless-macos.sh --uninstall` aus einer älteren
Version des Repos entfernt Programm und Dienste, danach `brew services stop redis`. Die Dokumente liegen weiter in `~/Paperless`;
übernehmen lassen sie sich mit `document_exporter` und `document_importer` von paperless. In EspoCRM danach im Posteingang
**Personen-Tags abgleichen** und **Fristen-Webhook einrichten**.

## Lizenz

Copyright (c) 2026 Patrick

Diese Erweiterung ist freie Software: Sie können sie unter den Bedingungen der
GNU Affero General Public License, wie von der Free Software Foundation veröffentlicht,
weitergeben und/oder verändern, entweder gemäß Version 3 der Lizenz oder (nach Ihrer Wahl)
jeder späteren Version. Den vollständigen Lizenztext finden Sie in [LICENSE](LICENSE).

Wenn Sie eine veränderte Fassung über ein Netzwerk für andere bereitstellen, müssen Sie
diesen Nutzern den Quellcode Ihrer Fassung zugänglich machen (§ 13 AGPLv3).

SPDX-License-Identifier: AGPL-3.0-or-later

### Quellen mitgelieferter Daten

Die Diagnosesuche nutzt die **ICD-10-GM Version 2026, Systematisches Verzeichnis** (© WHO; deutsche Fassung herausgegeben
vom Bundesinstitut für Arzneimittel und Medizinprodukte (BfArM) im Auftrag des Bundesministeriums für Gesundheit, erstellt
unter Verwendung der maschinenlesbaren Fassung des BfArM). Weitergabe nach den
[Downloadbedingungen des BfArM](https://www.bfarm.de/DE/Kodiersysteme/Services/Downloads/_node.html): Die Texte bleiben
unverändert (§ 62 UrhG), die Quelle wird genannt (§ 63 UrhG). Die Datei `Daten/icd10gm.json` enthält Kode, Titel (bei
Unterkodes mit dem Obertitel davor, wie die Klassifikation sie liest) und Einschlüsse; erzeugt mit `tools/icd-erzeugen.py`.
Die ICD-10-GM-Daten stehen nicht unter der AGPL.
