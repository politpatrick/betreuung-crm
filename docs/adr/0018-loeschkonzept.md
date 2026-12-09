# 0018 Löschkonzept: Aufbewahrung bis, Freigabe durch Admins, Löschprotokoll

**Status:** angenommen (Dezember 2026, Entscheidung des Nutzers; Plan 14b)

## Kontext

Beendete Akten enthalten Gesundheits-, Vermögens- und Familiendaten. Nach der DSGVO (Art. 5 Abs. 1 e, Art. 17) müssen sie
gelöscht werden, sobald sie nicht mehr gebraucht werden. Eine gesetzliche Aufbewahrungsfrist für Betreuungsakten gibt es
nicht. Maßgeblich ist, wie lange Ansprüche gegen die Betreuerin oder den Betreuer verjähren (§ 1826 BGB):
- höchstens 10 Jahre (§ 199 Abs. 3, 4 BGB),
- 30 Jahre bei Verletzung von Leben, Körper, Gesundheit oder Freiheit (§ 199 Abs. 2 BGB).

Der BdB empfiehlt deshalb 10 Jahre ab dem Folgejahr des Betreuungsendes und 30 Jahre für Unterlagen zu Gesundheitssorge
und Freiheitsentziehung. Der BVfB empfiehlt 5 Jahre. Für Vergütungsabrechnungen als Buchungsbelege des Büros gilt § 147
Abs. 3 und 4 AO: 8 Jahre ab Ende des Jahres.

## Entscheidung

- Feld **„Aufbewahrung bis“** an der Person. Es wird berechnet, sobald die Akte beendet ist (Aufgehoben, Abgegeben,
  Verstorben, Archiviert):
  - Grundlage ist das Ende des Jahres, in dem die Betreuung endete. Das Ende kommt vom Vorgang „Rechtliche Betreuung“,
    sonst vom Sterbedatum, sonst vom Tag der ersten Berechnung.
  - Dazu kommen 10 Jahre, oder 30 Jahre, wenn die Akte eine Genehmigung zu Unterbringung, freiheitsentziehender,
    ärztlicher Zwangs- oder gefährlicher ärztlicher Maßnahme enthält.
  - Die Frist endet nie vor dem Ende der Aufbewahrung der letzten Vergütungsabrechnung (8 Jahre).
  - Von Hand geändert, bleibt der Wert, bis die Akte wieder aktiv wird.
  - Ein täglicher Job rechnet nach und legt für abgelaufene Akten einmal die Aufgabe „Akte zur Löschung freigeben“ für
    die zuständige Person an.
- **Gelöscht wird nur nach Freigabe durch einen Admin** (Menü ▾ an der Person). Vorher zeigt ein Dialog den Umfang und
  bietet das Übergabepaket an.
- **Endgültig, nicht nur als gelöscht markiert**, fallen weg:
  - die Person mit allem, was an ihr hängt,
  - Vorgänge mit Aufgaben, Terminen, Telefonaten und E-Mails,
  - Verlauf, Benachrichtigungen und Vergütungsabrechnungen,
  - Dokumente nur dieser Person samt Dateien,
  - Kontaktpersonen ohne Rolle in einer anderen Akte und ohne Institution,
  - nicht mehr benutzte E-Mail-Adressen und Telefonnummern.
- **paperless:** Dokumente mit dem Tag der Person werden gelöscht, auch aus dem Papierkorb. Trägt ein Dokument auch den
  Tag einer anderen Person, wird nur dieser Tag entfernt. Danach wird der Tag gelöscht. Ist paperless nicht erreichbar,
  wird nichts gelöscht.
- **Löschprotokoll** (`BetreuungLoeschung`, nur Admins) ohne Namen und Inhalte, als Nachweis nach Art. 5 Abs. 2 DSGVO.
  Es enthält Aktennummer, Aktenzeichen, Gericht, Status, Zeitraum, „Aufbewahrung bis“, Umfang, wer gelöscht hat und wann.

## Folgen

- Institutionen im Adressbuch bleiben, ebenso Dokumente, die auch zu anderen Personen gehören. Bei diesen wird nur die
  Verknüpfung gelöst.
- In Datensicherungen bleiben die Daten, bis die jeweilige Sicherung abläuft (paperless-Export: 30 Tage).
- Verworfen:
  - automatisches Löschen ohne Freigabe, weil es nicht umkehrbar ist,
  - Markieren als gelöscht nach EspoCRM-Art, weil die Daten dann in der Datenbank blieben,
  - ein Protokoll mit Namen, weil es selbst personenbezogen wäre.
