# Betreuung

Aktenführung für die rechtliche Betreuung (§§ 1814 ff. BGB) in einem Berufsbetreuungsbüro: betreute Personen, ihre
Themen, die zu erledigenden Schritte, Schriftverkehr und die Vergütung nach VBVG.

## Akte

**Betreute Person**:
Der Mensch, für den das Büro eine rechtliche Betreuung führt; Mittelpunkt jeder Akte.
_Avoid_: Klient, Mandant, Betreuter (als Feld- oder Menüname), Kunde

**Betreuer**:
Die Person im Büro, die die Betreuung führt; erscheint als Absender von Briefen und Vergütungsanträgen.
_Avoid_: Benutzer (wenn die Rolle gemeint ist), Sachbearbeiter

**Büro-Namen**:
Die Namen, unter denen das Büro in Schreiben auftaucht (Benutzer, Absender der Abrechnungsvorlagen); sie stehen in
fast jeder Anschrift und kennzeichnen daher weder eine betreute Person noch einen Absender.

**Vorgang**:
Ein Thema der Akte (Aktenregister) einer betreuten Person, z. B. „Bürgergeld“ oder „Haftpflichtversicherung“; bündelt
Schriftverkehr und Aufgaben zu diesem Thema.
_Avoid_: Fall, Case, Angelegenheit (als Objektname), Akte

**Verzeichnis**:
Die Seite mit den Listen aller Vorgänge, Aufgaben, Kontakte, Dokumente, Institutionen und Personen des Büros,
getrennt durch Reiter; ersetzt deren einzelne Menüpunkte. Die Akte einer Person zeigt dieselben Bestände nur für sie.
_Avoid_: Übersicht, Kartei, Listen (als Menüname)

**Volltext**:
Suche in allen Texten eines Eintrags und seinem Verlauf, bei Dokumenten im erkannten Text aus paperless; Gegenstück ist
die Suche über die **Spalten** der Liste. Das Ergebnis grenzt die Liste ein, mit der Fundstelle unter dem Treffer.
_Avoid_: Inhaltssuche, Tiefensuche

**Vorgangsart**:
Das Themengebiet eines Vorgangs (Gesundheitssorge, Wohnen, Behörden und Sozialleistungen …). Nie ein Arbeitsschritt.
_Avoid_: Typ, Kategorie

**Rechtliche Betreuung (Vorgang)**:
Der Vorgang, der das Betreuungsverfahren selbst abbildet; jede betreute Person hat genau einen. Seine Institution ist
das Betreuungsgericht; an ihm hängen Berichtspflichten und Vergütung.
_Avoid_: Betreuungsverfahren (als eigenes Objekt)

**Vorgangsstatus**:
Offen, Ruhend oder Abgeschlossen.
_Avoid_: Neu, Zugewiesen, Geschlossen, Abgelehnt

**Aufgabe**:
Etwas, das abzuarbeiten ist – Antrag, Widerspruch, Klage, Genehmigung, Schriftverkehr, Bericht –, mit Fälligkeit; hängt
nach Möglichkeit an einem Vorgang.
_Avoid_: Frist (für die Aufgabe selbst), To-do, Ticket

**Aufgabenart**:
Die Art einer Aufgabe (Antrag, Widerspruch, Genehmigung beantragen, Jahresbericht, Vergütungsantrag …).
_Avoid_: Fristart

**Frist**:
Das Fälligkeitsdatum einer Aufgabe, z. B. das Ende einer Widerspruchsfrist.

**Berichtspflichten**:
Die gesetzlich vorgegebenen Aufgaben gegenüber dem Betreuungsgericht: Vermögensverzeichnis, Anfangsbericht,
Jahresbericht, Rechnungslegung, Überprüfung/Verlängerung; sie gehören zum Vorgang „Rechtliche Betreuung“.

**Betreuungsende**:
Der Abschluss einer Betreuung für das Büro, auf einem von drei Wegen: Aufhebung, Abgabe oder Tod der betreuten Person.
_Avoid_: Beendet (als Status)

**Aufhebung**:
Das Gericht hebt die Betreuung auf; die Person lebt und braucht keine Betreuung mehr.

**Abgabe**:
Die Betreuung geht an eine andere Betreuerin oder einen anderen Betreuer über (Betreuerwechsel); das Büro erstellt den
Schlussbericht.
_Avoid_: Übergabe, Betreuerwechsel (als Status)

**Kontakt** (bis 14.12.2026 „Kontaktnachweis“):
Ein festgehaltener Termin, ein Telefonat oder eine Aktennotiz zur betreuten Person – mit Art, Datum, „mit wem“ (mit der
Person oder für die Person mit Dritten) und Inhalt. Im Kalender als Termin sichtbar. Im Code der Bereich `Meeting`.
_Avoid_: Termin (für Telefonate und Notizen), Anruf (gibt es nicht mehr als eigene Art), Kontaktnachweis (alter Name)

**Persönlicher Kontakt**:
Ein Kontakt *mit der betreuten Person* – Hausbesuch, im Büro, in Klinik oder Heim, per Telefon, Video oder
schriftlich; keine Aktennotiz. Zählt für „Letzter persönlicher Kontakt“ und die Kontaktangaben im Jahresbericht (6.1).
_Avoid_: Besuch, Termin

**Gesprächsführung**:
Ein Gespräch nach einem Leitfaden, Schritt für Schritt (Stammdaten aktualisieren, Jahresbericht-Gespräch, Erstgespräch);
das Ergebnis geht in die Akte, das Gespräch selbst wird ein Kontaktnachweis.
_Avoid_: Interview, Fragebogen

**Aktennotiz**:
Ein Kontaktnachweis der Art „Aktennotiz“: ein Vermerk zur Akte ohne Begegnung, z. B. eine Rücksprache oder Entscheidung.
_Avoid_: interner Brief (dafür war früher „Ich (intern)“ als Empfänger gedacht)

**Aufgabenbereich**:
Was das Gericht dem Betreuer übertragen hat (§ 1815 BGB), an der Person als Auswahl „Aufgabenkreise“. Unterbringung,
freiheitsentziehende Maßnahmen, Aufenthalt im Ausland, Umgang, Telekommunikation und Post zählen nur, wenn sie
ausdrücklich angeordnet sind; Kontrollbetreuung nach § 1815 Abs. 3 BGB.
_Avoid_: Fernmeldeverkehr (heißt jetzt Telekommunikation)

**Archiv**:
Die Dokumente in paperless, im CRM unter dem Menüpunkt Archiv zu suchen, anzusehen und zu bearbeiten (ADR 0024); die
Einrichtung von paperless bleibt in paperless.

**Ansicht** (im Archiv):
Eine gemerkte Suche mit allen Filtern unter einem Namen, je Nutzer; ein Klick wendet sie wieder an.

**Eigenes Feld**:
Ein Stammdatenfeld, das das Büro unter Vorlagen → Eigene Felder ergänzt; steht in einer Zeile der Themenkarten und
überall dort, wo die Themenkarten erscheinen. Ausblenden statt löschen, sobald jemand etwas eingetragen hat (ADR 0023).

**Genehmigung**:
Ein Beschluss des Betreuungsgerichts, der eine Maßnahme erlaubt (z. B. Unterbringung, Wohnungsaufgabe,
Grundstücksgeschäft), mit Art und gegebenenfalls Gültigkeit bis zu einem Datum. Das Beantragen ist eine Aufgabe
(„Genehmigung beantragen“). Fehlt bei der Person der Aufgabenbereich, den die Genehmigung voraussetzt, weist die
Genehmigung oben darauf hin.
_Avoid_: Genehmigung Betreuungsgericht (für die Aufgabe)

**Aktenzeichen**:
Das gerichtliche Aktenzeichen des Betreuungsverfahrens; unterscheidet gleichnamige betreute Personen.

**Aktennummer**:
Die fortlaufende Nummer, unter der das Büro die Akte einer betreuten Person führt.
_Avoid_: Aktenzeichen (das ist das des Gerichts)

**Aufbewahrung bis**:
Bis wann die Akte einer beendeten Betreuung aufbewahrt wird; danach wird sie nach Freigabe endgültig gelöscht.
_Avoid_: Löschfrist, Archivierungsdatum

**Vertretung**:
Wer eine abwesende Betreuerin oder einen abwesenden Betreuer für einen festen Zeitraum vertritt und dafür Zugang zu
deren Akten bekommt.
_Avoid_: Verhinderungsbetreuung (vom Gericht bestellt, Feld an der Person), Stellvertretung (rechtliche Vertretung der
betreuten Person)

**Änderungsprotokoll**:
Wer wann was an einer Akte geändert hat, mit altem und neuem Wert, dazu angelegte und gelöschte Einträge und
Änderungen an Rollen.
_Avoid_: Verlauf (das ist die Zeitleiste der Akte mit Notizen und Ereignissen), Löschprotokoll

**Löschprotokoll**:
Nachweis, dass und wann eine Akte gelöscht wurde, ohne Namen und Inhalte.
_Avoid_: Papierkorb (dort ist nichts endgültig gelöscht)

**Serienbrief**:
Ein Schreiben mit demselben Text für viele Akten, an die betreuten Personen selbst oder an deren Beteiligte einer
Rolle; jeder Brief liegt danach in seiner Akte.
_Avoid_: Rundschreiben (nur die Variante an die betreuten Personen), Massenbrief

**Übergabepaket**:
Die ganze Akte einer betreuten Person als eine Datei, zum Abgeben, Archivieren oder Wiedereinspielen; eingespielt
entsteht daraus immer eine neue Akte.
_Avoid_: Export, Backup (das ist die Sicherung der ganzen Datenbank)

**Aktenstatus**:
Stand der Akte einer betreuten Person: aktiv, ruhend (vorübergehend nichts zu tun), aufgehoben, abgegeben,
verstorben oder archiviert (abgeschlossen und nur noch aufbewahrt).

**Betreuungsart**:
Vorläufig (per einstweiliger Anordnung), endgültig oder als Verhinderungsbetreuung bestellt.

**Stammblatt**:
Die strukturierte Übersicht über die Lebenslage der betreuten Person (Basisdaten, Verfahren, Lebensbereiche, Finanzen,
Vorsorge), die nach dem Erstgespräch über Wochen wächst.
_Avoid_: Akte (ist die ganze Ablage), Anamnese

**Standardvorgang**:
Ein Thema aus dem Katalog der Vorgänge (z. B. Krankenversicherung, Mietwohnung), mit zuständigen Rollen und
Stammblatt-Zeilen; aus den Stammdaten wird vorgeschlagen, welche Standardvorgänge eine Person als Vorgang braucht.
_Avoid_: Vorgangsvorlage

**Aufgabenvorlage**:
Muster für einen wiederkehrenden Ablauf (z. B. Pflegegrad beantragen): legt Aufgaben mit Fristen in einem bestehenden
Vorgang an, mit Beteiligten der zuständigen Rolle, vorbefüllter Beschreibung und Stammblatt-Zeile.
_Avoid_: Vorgangsvorlage (Vorlagen legen keine Vorgänge an)

**Ergebnis** (einer Aufgabe):
Was beim Erledigen herausgekommen ist (z. B. „Pflegegrad 3 ab 01.03.“); wird neuer Stand der Stammblatt-Zeile.

**Neuer Stand**:
Eine Veränderung an einem Stammblatt-Merkmal ab einem Datum; der bisherige Stand endet am Vortag und bleibt im Verlauf.
_Avoid_: Bearbeiten (überschreibt, nur für Korrekturen)

**Angabe**:
Ein Eintrag einer Liste in einer Themenkarte: Diagnose (mit ICD-10-Kode), Medikament (mit Dosierung), Allergie oder
Hilfsmittel, mit seit/bis und Nachweis.
_Avoid_: Freitextfeld „Diagnosen“, „Medikamente“

**Ziel**:
Was mit der betreuten Person in einem Lebensbereich erreicht werden soll, mit ihrem Wunsch dazu, bis wann und Stand
(offen, in Arbeit, erreicht, teilweise erreicht, nicht erreicht, aufgegeben). Maßnahmen dazu sind Aufgaben.
_Avoid_: Ziel/Maßnahme als Freitext

**Unterstützungsform**:
Wie eine Aufgabe erledigt wurde: Beratung, unterstützte Entscheidung, gemeinsames Handeln, stellvertretend mit oder
ohne Rücksprache – macht „Unterstützung vor Vertretung“ (§ 1821 BGB) im Bericht sichtbar.

**Akutcheck**:
Prüfung im Erstgespräch, wo sofort gehandelt werden muss (Geld, Wohnung, Energie, Krankenversicherung, Medikamente,
Pflege, Fristen, Pfändung, Strafverfahren, Haustiere/Schlüssel, Gefährdung); je Thema mit Bedarf eine Aufgabe.

**Registrierung (BtOG)**:
Eintragung als beruflicher Betreuer bei der Stammbehörde (§§ 23–25 BtOG) mit Nachweisen: Führungszeugnis und
Schuldnerauskunft alle drei Jahre, Berufshaftpflicht, Sachkunde, Mitteilung der VBVG-Feststellung, Bestandsmeldung
alle sechs Monate.

**Themenkarte**:
Darstellung einer Stammblatt-Zeile mit den zugehörigen Feldern der Person, Listen von Angaben und der Einschätzung
(Ist-Stand, Ressourcen, Wunsch, Ziel) an einer Stelle; jede Angabe gibt es nur einmal.

**Stammblatt-Merkmal**:
Eine Zeile des Stammblatts in einem Lebensbereich mit Ist-Stand, Ressourcen, Wunsch der Person, Ziel/Maßnahme sowie
Quelle (Person, Dokument, Dritte, eigene Beobachtung) und Status (bestätigt, offen, nicht erforderlich).

## Adressbuch

**Rolle in der Akte**:
Was eine Institution oder Person für eine bestimmte betreute Person ist (Hausärztin, Krankenkasse, Vermieter,
Tochter …), mit Zusatz als Unterscheidung bei mehreren in derselben Rolle. Gilt nur für diese Akte.
_Avoid_: Rolle (Kontaktfeld) – das ist die allgemeine Rolle der Person im Adressbuch

**Beteiligte**:
Alle Institutionen und Personen, die mit einer betreuten Person verknüpft sind, mit ihrer Rolle in der Akte.

**Notfallkontakt**:
Beteiligte Person, die im Notfall zu benachrichtigen ist; erscheint in der Notfallübersicht.

**Adressbuch**:
Alle Institutionen und Personen, mit denen das Büro schreibt; zugleich die Liste der Absender und Empfänger.
_Avoid_: Korrespondenten (außerhalb von paperless), Firmen, Accounts

**Institution**:
Oberbegriff für Organisation und Organisationseinheit.
_Avoid_: Firma, Konto, Account

**Organisation**:
Eine eigenständige Institution, z. B. „Jobcenter Kreis Musterland“ oder „Amtsgericht Musterstadt“.

**Organisationseinheit**:
Ein Teil einer Organisation mit eigener Anschrift oder Zuständigkeit, z. B. „Geschäftsstelle Musterstadt“; trägt ihre
Organisation im Namen.
_Avoid_: Abteilung, Filiale, Unterkonto

**Postanschrift** / **Hausanschrift**:
Die zwei Anschriften einer Institution. Die Postanschrift (auch ein Postfach) gilt für Briefe und Anträge; fehlt sie,
gilt die Hausanschrift, der Sitz bzw. die Besucheranschrift.
_Avoid_: Rechnungsadresse, Lieferadresse

**Person** (Adressbuch; bis 14.12.2026 „Kontakt“):
Ein Mensch im Adressbuch – Ansprechpartner einer Institution oder Privatperson. Im Code der Bereich `Contact`.
_Avoid_: Kontakt (heißt jetzt der festgehaltene Termin, das Telefonat, die Notiz), betreute Person (eigener Bereich)

**Ansprechpartner**:
Eine Person, die zu einer Institution gehört, z. B. die zuständige Sachbearbeiterin.
_Avoid_: Kontakt, Mitarbeiter

**Privatperson**:
Eine Person ohne Institution, z. B. Vermieter oder Angehörige.
_Avoid_: Kontaktperson (als Objektname), Privatkontakt

**Betreuungsgericht**:
Das für das Betreuungsverfahren zuständige Gericht bzw. dessen Betreuungsabteilung; Institution des Vorgangs
„Rechtliche Betreuung“.

## Schriftverkehr

**Dokument**:
Ein Schriftstück in der Akte – eingegangene Post oder eigenes Schreiben – mit betroffener Person, Absender, Empfänger
und optional Vorgang und Ansprechpartner.
_Avoid_: Datei, Anhang, Scan (für das abgelegte Schriftstück)

**Posteingang**:
Die noch nicht zugeordneten Scans, die einer betreuten Person, einem Absender und einem Vorgang zugeordnet werden.
_Avoid_: Inbox, Eingangskorb

**Absender** / **Empfänger**:
Wer ein Dokument geschrieben bzw. erhalten hat: Eintrag des Adressbuchs, betreute Person oder Betreuer.

**Fassung**:
Ein gespeicherter Stand eines bearbeiteten Dokuments; jede neue Fassung wird im Archiv abgelegt.
_Avoid_: Version (für Dokumentstände)

**Briefvorlage**:
Eine Word-Vorlage mit Platzhaltern, aus der ein Schreiben an einen Empfänger entsteht.

**eBO**:
Besonderes elektronisches Bürger- und Organisationenpostfach: sicherer Übermittlungsweg zu Gerichten für Betreuer:innen,
geführt mit einem zugelassenen eBO-Programm außerhalb des CRM. Daneben gibt es **Mein Justizpostfach** (MJP), das
kostenlos ist, aber nur für einzelne Sendungen taugt.
_Avoid_: beA (Anwaltspostfach), beBPo (Behördenpostfach), De-Mail

## Vermögenssorge

**Regelmäßige Zahlung**:
Eine laufende Einnahme oder Ausgabe der betreuten Person (z. B. Rente, Miete, Bürgergeld) mit Gegenseite aus dem
Adressbuch, Betrag, Turnus, Beginn und gegebenenfalls Ende.
_Avoid_: Buchung, Dauerauftrag (das ist nur eine Art, eine Ausgabe zu zahlen)

**Leistungsart**:
Woraus eine regelmäßige Einnahme stammt (Altersrente, Erwerbsminderungsrente, Bürgergeld, Grundsicherung, Wohngeld,
Werkstattlohn …); fasst die Einnahmen zu den Einkommensarten der Person zusammen.
_Avoid_: Kategorie (ist die Zeile im Stammblatt B7a), Einkommensart (als Feld – sie ergibt sich aus den Einnahmen)

**Folgezahlung**:
Die Fortsetzung einer regelmäßigen Zahlung mit geändertem Betrag oder anderen Angaben ab einem neuen Beginn; die
bisherige endet am Vortag.
_Avoid_: Änderung (überschreibt den Verlauf)

**Vermögensposten**:
Ein Konto, ein Vermögensgegenstand oder eine Verbindlichkeit der betreuten Person (z. B. Girokonto, Depot, Lebensversicherung,
Fahrzeug, Ratenkredit), mit Institut, Nummer und gegebenenfalls Eröffnungs- und Auflösungsdatum.
_Avoid_: Konto (ist nur eine Art), Vermögenswert (meint nicht die Verbindlichkeiten)

**Stand**:
Der Wert eines Vermögenspostens an einem Stichtag, möglichst mit Nachweis (Kontoauszug, Jahresmitteilung). Für einen
Stichtag zählt der letzte Stand bis zu diesem Tag.
_Avoid_: Saldo (meint bei Zahlungen den Überschuss oder Fehlbetrag)

**Kontobewegung**:
Ein einzelner Geldein- oder -ausgang auf einem Konto oder in der Barkasse der betreuten Person, mit Buchungstag, Betrag
(Eingang positiv, Ausgang negativ), Gegenseite, Verwendungszweck und Kategorie; meist aus dem Kontoauszug übernommen.
_Avoid_: Zahlung (ist die regelmäßige Zahlung), Umsatz, Transaktion

**Gegenseite**:
Wer Geld schickt oder bekommt: als Text aus dem Kontoauszug und, wo die IBAN eindeutig passt, verknüpft mit einer
Institution, einem Kontakt oder einer betreuten Person (über ihr Konto).
_Avoid_: Partner (meint bei regelmäßigen Zahlungen dasselbe, im Kontoauszug „Empfänger/Auftraggeber“)

**Kassenbuch**:
Die Kontobewegungen der Barkasse (Vermögensposten der Art „Bargeld“), von Hand erfasst, mit Beleg oder Quittung.
_Avoid_: Taschengeldkonto

**Umbuchung**:
Eine Kontobewegung zwischen eigenen Konten oder der Barkasse der betreuten Person (z. B. Bargeldabhebung für die Kasse);
weder Einnahme noch Ausgabe.

**Haushaltsbuch**:
Die Kontobewegungen aller Konten und der Barkasse einer Person in einem Zeitraum, nach Kategorien zusammengefasst, mit
Anfangs- und Endbestand.

**Rechnungslegung**:
Die jährliche Abrechnung gegenüber dem Betreuungsgericht über die Verwaltung des Vermögens (§ 1865 BGB): Anfangsbestand,
Einnahmen und Ausgaben, Endbestand, mit Belegen.
_Avoid_: Abrechnung (meint die Vergütungsabrechnung)

**Reinvermögen**:
Summe der Vermögensposten abzüglich der Verbindlichkeiten zu einem Stichtag.

**Bestandsliste**:
Liste der vom Büro geführten Betreuungen mit Aktenzeichen, Amtsgericht, Beginn und gegebenenfalls Ende – zu einem
Stichtag oder für einen Zeitraum; Grundlage der Mitteilungen an die Stammbehörde.

**Mitteilung an die Stammbehörde**:
Was eine berufliche Betreuerin der Stammbehörde nach § 25 BtOG mitteilen muss (Änderung von Umfang oder Organisation,
Ermittlungs-, Straf- oder Insolvenzverfahren, Wegfall der Berufshaftpflicht, Ergebnis der VBVG-Feststellung, Nachweise
alle drei Jahre, Bestandsmeldung) – mit eingetreten am, mitgeteilt am und Nachweis.
_Avoid_: Meldung (allein; „Bestandsmeldung“ ist eine Art der Mitteilung), Anzeige

**Vergütungsstufe**:
Die Eingruppierung einer Berufsbetreuerin nach § 8 VBVG, festgestellt im Feststellungsverfahren: Stufe 1 oder Stufe 2
(Hochschulabschluss; seit dem VBVG 2026 nur zwei Stufen). Bestimmt die Abrechnungsvorlage.
_Avoid_: Vergütungstabelle A/B/C (altes Recht), Einstufung

## Vergütung

**Abrechnung**:
Ein Vergütungsantrag für einen Abrechnungszeitraum einer betreuten Person nach VBVG bzw. § 1878 BGB.
_Avoid_: Rechnung (für den Antrag), Liquidation

**Abrechnungsvorlage**:
Die Sätze und Absenderangaben, nach denen abgerechnet wird (Berufsbetreuer Stufe 1/2, Verein, Ehrenamt).
_Avoid_: Tarif, Preisliste

**Ausschlussfrist**:
Die Frist, nach deren Ablauf der Vergütungsanspruch erlischt; vor ihr entsteht eine Aufgabe „Vergütungsantrag“.
