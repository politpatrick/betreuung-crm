# 0013 Themenkarten und Angaben: jede Angabe nur einmal, Listen statt Freitext

**Status:** angenommen (Dezember 2026, Entscheidung des Nutzers)

## Kontext

Im Reiter *Gesundheit & Vorsorge* gab es jedes Thema zweimal: als Feld der Person (Pflegegrad, Diagnosen,
Medikamente, Vorsorgevollmacht + Aufbewahrung …) und als Stammblatt-Zeile mit Ist-Stand, Wunsch und Ziel. Viele Felder
waren Freitext, obwohl inhaltlich eine Auswahl oder eine Liste passt (Diagnose mit ICD-Kode, Medikament mit Dosierung,
Aufbewahrungsort), und Feld und Zeile waren nicht verbunden. Beim Umbau waren die Freitextfelder praktisch leer.

## Entscheidung

1. **Themenkarte je Stammblatt-Zeile** (Bereich mit `darstellung: karten`): oben die Felder der Person, die zum Thema
   gehören (direkt in der Karte bearbeitbar), darunter Listen von **Angaben**, dann die Einschätzung (Ist-Stand,
   Ressourcen, Wunsch, Ziel); daneben Beteiligte, Vorgang, Aufgaben, Quelle/Status, Neuer Stand, Verlauf. Welche Felder
   und Listen zu welcher Zeile gehören, steht im Stammblatt-Katalog (`angaben`). Die Feldbereiche „Gesundheit“ und
   „Vorsorge“ entfallen im Layout.
2. **Angabe** als eigenes Objekt mit Art (Diagnose, Medikament, Allergie, Hilfsmittel), Bezeichnung, seit/bis,
   Ärztin/Arzt, Nachweis und artspezifischen Feldern (ICD-Kode und notfallrelevant, Dosierung und Bedarf, Reaktion,
   Kostenträger). Ein Eintrag je Diagnose/Medikament statt eines Textblocks; beendete Einträge bleiben mit „bis“.
3. **Diagnosen aus dem ICD-10-GM 2026** (BfArM): Suche über Titel, Kode und Einschlüsse, unveränderte amtliche Texte
   mit Quellenangabe; freie Bezeichnungen bleiben möglich. Allergien und Hilfsmittel aus einer Grundliste, ergänzt um im
   Büro schon benutzte Bezeichnungen.
4. **Aufbewahrungsorte** (Vorsorgevollmacht, Patientenverfügung, Testament) werden ergänzbare Auswahllisten.
5. **Platzhalter bleiben**: `{{betreuter.diagnosen}}`, `…notfallDiagnosen`, `…medikamente`, `…allergien`,
   `…hilfsmittel` kommen aus den Angaben (eine Zeile je Eintrag), dazu Tabellenlisten `angaben.<art>`.

## Folgen

- Bestand: Freitext der alten Felder wird bei der Installation als Angaben übernommen (eine je Zeile) und das alte
  Feld geleert; vorhandene Aufbewahrungsorte werden in die Auswahlliste aufgenommen.
- Hinweise `feld:diagnosen` … in Standardvorgängen gelten als `angabe:<art>`; neue Hinweise heißen `angabe:diagnose`.
- Die ICD-Suchliste (`Daten/icd10gm.json`) erzeugt `tools/icd-erzeugen.py` aus der aufbereiteten Fassung des
  BfArM; bei einer neuen ICD-Version neu erzeugen.
- Seit 1.20.0 sind alle Stammblatt-Bereiche Karten; jede Karte hat mindestens ein Feld oder eine Liste (Test). Die
  Feldbereiche „Wohnen“ und „Biografie“ und die Felder Kinder/Religion im Personen-Bereich entfallen dafür.
- Reiter mit Karten (`imBearbeiten` in `betreuungReiter`) bleiben unter „Bearbeiten“ anklickbar und zeigen ihre Karten.
