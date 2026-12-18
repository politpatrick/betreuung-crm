# 0012 Standardvorgänge: Themen-Vorgänge aus den Stammdaten ableiten

**Status:** angenommen (Dezember 2026, Entscheidung des Nutzers)

## Kontext

Vorgänge sind die Themen der Akte (ADR 0001) – beim Nutzer je Gegenüber oder Lebensbereich: „Krankenversicherung“,
„Pflegekasse“, „Bürgergeld“, „Haftpflichtversicherung“, „Mietwohnung – Hauptstraße 20“, „Pflegeheim“. Mit Stammblatt,
Rollen in der Akte, Zahlungen und Vermögen kennt die Akte die Themen einer Person bereits; jedes Stammdatum soll in
einem Vorgang bearbeitet werden können, und Aufgaben sollen aus Stammdaten wie aus Vorgängen entstehen.

## Entscheidung

1. **Katalog der Standardvorgänge** als bearbeitbares Objekt (mitgeliefert befüllt, Kennung + Prüfsumme wie bei den
   Aufgabenvorlagen): Name (mit Platzhaltern), Vorgangsart, Aufgabenkreis, zuständige Rollen, Stammblatt-Zeilen,
   Hinweise aus der Akte (`feld:`, `zahlung:`, `vermoegen:`), Beschreibung. Jede Stammblatt-Zeile außer Biografie gehört
   zu mindestens einem Standardvorgang.
2. **Ableiten per Vorschlagsliste** („Vorgänge aus Stammdaten“): je Standardvorgang die Gründe aus der Akte, vorhandene
   Vorgänge erkannt, empfohlene angehakt; angelegt wird mit Institution/Kontakten aus der Rolle und Beschreibung aus der
   Akte. Kein automatisches Anlegen beim Speichern. Aus einer Stammblatt-Zeile ohne Vorgang: „Vorgang zum Thema anlegen“.
3. **Vorgang ↔ Standardvorgang** (Feld am Vorgang): die Stammblatt-Zeile zeigt ihren Themen-Vorgang; Aufgabenvorlagen
   hängen an einem Standardvorgang und finden darüber den Vorgang der Person (auch wenn er anders heißt). Bestehende
   Vorgänge werden bei der Installation über ihren Namen zugeordnet (nur leeres Feld).
4. **Aufgaben aus beiden Richtungen:** aus der Stammblatt-Zeile (Vorlage oder einzeln, im Themen-Vorgang der Zeile) und
   aus dem Vorgang (Vorlagen des Themas oben, Aufgaben landen dort).

## Folgen

- Feldnamen-Hinweise (`feld:pflegegrad`) und Stammblatt-Zeilen stehen als Text im Standardvorgang – bei Umbenennungen
  von Feldern oder Katalogzeilen mitziehen (Test `standardvorgaenge-test` prüft die Abdeckung).
- „Rechtliche Betreuung“ bleibt der automatisch angelegte Verfahrensvorgang, kein Standardvorgang.

## Nachtrag Dezember 2026: Abgrenzung und Hinweise mit Bedingung

- **Hinweise mit Bedingung** (Wunsch des Nutzers: Vorschläge aus den Stammdaten, die zueinander passen):
  `feld:x=Wert`, `feld:x!=Wert`, `aufgabenbereich:X`, `leistung:<Leistungsart der Zahlung>`, `vermoegen:<Art>`,
  `genehmigung:<Text der Art>`; „a & b“ in einer Zeile heißt: beide. So schließen sich Mietwohnung und Einrichtung über
  die Wohnform aus, „Schuldnerberatung nicht erforderlich“ schlägt keine Schulden vor, Renten und Sozialleistungen
  kommen aus der Leistungsart statt aus dem Namen der Zahlung. Der Test prüft, dass jedes Feld, jeder Wert, jeder
  Aufgabenbereich und jede Leistungsart im Katalog existiert.
- **Jedes Stammdatum in einem Vorgang:** Der Vorgang zeigt alle Felder der Themenkarten seiner Zeilen (nicht nur die
  aus den Hinweisen); die Beschreibung beim Anlegen nennt die Stammdaten des Themas, die Patientenverfügung nur noch
  unter „Vorsorge“.
- **Neue Themen** je Gegenüber: Freiheitsentziehende Maßnahmen, Aufenthaltsrecht, Kindergeld (Familienkasse),
  Arbeitslosengeld (Agentur für Arbeit), Hilfe zur Pflege, Unterhalt, Immobilie, Erbschaft und Nachlass, Fahrzeug,
  Kontrollbetreuung; „Behörden und Ausweise“ heißt „Ausweis und Meldewesen“.

## Nachtrag Dezember 2026: Maßnahmenkatalog des Nutzers (67 Maßnahmen)

Der Nutzer hat einen Katalog mit 67 Standardmaßnahmen und 449 Stammdatenfeldern vorgelegt. M-001 bis M-037 entsprechen
dem bisherigen Katalog. Von den 30 neuen sind **12 eigene Standardvorgänge** geworden (je eigenes Gegenüber): Kinder,
Sorge und Umgang; Trennung und Scheidung; Vollmachten Dritter – Prüfung und Widerruf; Verträge und Abonnements;
Gewerbe und Selbstständigkeit; Ansprüche aus Schäden; Wohnungsauflösung; Wohnraumanpassung; Ambulante Pflege /
Pflegedienst; Rehabilitation; Elterngeld und Unterhaltsvorschuss; Ausbildungsförderung. Die übrigen gehen in vorhandene
Vorgänge mit demselben Gegenüber auf (z. B. Kaution und Räumung → Mietwohnung, Depots und Krypto → Bank, Bußgelder →
Gerichts- und Strafverfahren, Betreuungsverfahren → der automatische Verfahrensvorgang) oder sind einmalige Arbeit und
damit **Aufgabenvorlagen** (Kündigungsschutzklage, Bußgeld-Einspruch, Auskunft nach Art. 15 DSGVO, Akteneinsicht,
Reise, Nebenkostenabrechnung, Räumung, Vollmachtswiderruf, Wohnungsauflösung, Reha, Elterngeld, BAföG-Folgeantrag,
Schadensersatz, Vertrag kündigen).

- Die Felder des Katalogs sind nicht 1:1 übernommen: Behörden und Ansprechpartner sind **Rollen** (mit Aktenzeichen),
  Beträge und Bewilligungszeiträume **Zahlungen**, Konten, Depots, Fahrzeuge und Schulden **Vermögen**, Fristen
  **Aufgaben**, Beschlüsse **Genehmigungen**, Bescheide und Urkunden **Dokumente**. Neu an der Person sind 31 Felder, die
  wirklich einmal je Person gelten (z. B. Aufenthaltstitel, elterliche Sorge, Kaltmiete/Betriebskosten/Heizkosten,
  Wertmarke, Beratungsbesuch nach § 37 Abs. 3 SGB XI); dazu zwei Zeilen der Themenkarten (Aufenthaltstitel, Urkunden),
  sieben Rollen, neue Leistungs-, Vermögens- und Genehmigungsarten und der Freibetrag am P-Konto.
- **Nicht übernommen:** Tresor- und Schlüsselkasten-Codes, Geräte-PINs, TAN-Verfahren, Wiederherstellungsschlüssel –
  in der Akte steht nur, wo etwas verwahrt ist.
- **Neuer Hinweis** `position:<Position der Zahlung>` (z. B. „Mitgliedschaften, Abonnements“), weil `zahlung:` nur im
  Namen sucht.
- Die Namen von M-014 und M-034 bleiben wie bisher, weil vorhandene Vorgänge über den Namen zugeordnet werden.
