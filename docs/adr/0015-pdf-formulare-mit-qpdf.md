# 0015 PDF-Formulare mit qpdf füllen

**Status:** angenommen (Dezember 2026, Entscheidung des Nutzers)

## Kontext

Viele Anträge gibt es nur als ausfüllbares PDF (Behörden, Länderformulare). Sie sollen aus der Akte vorbefüllt und
der Rest im Browser ausgefüllt werden (Plan 2c.8). PHP selbst kann PDF-Formulare nicht zuverlässig füllen: Behördenformulare
nutzen komprimierte Objektströme, Verschlüsselung (Schreibschutz) und oft zusätzlich XFA.

## Entscheidung

- **qpdf** (Apache-2.0) liest die Formularfelder als JSON und setzt die Werte (`--update-from-json`), erzeugt deren
  Darstellung (`--generate-appearances`) und hebt den Schreibschutz auf. Ein XFA-Teil wird entfernt, damit jedes
  Programm die Felder zeigt. qpdf liegt auf dem Server (Homebrew/apt); Pfad in der Config `betreuungQpdf`, sonst
  übliche Orte. Fehlt es, meldet die Erweiterung das deutlich.
- **Formular** als Vorlage mit Feldzuordnung (`PDF-Feld = Wert mit Platzhaltern`, Bedingungen wie in Word-Vorlagen);
  erzeugt im Briefdialog neben den Briefvorlagen, abgelegt als PDF-Dokument der Person (Feld *Formular*).
- **ONLYOFFICE** öffnet solche PDFs zum Ausfüllen; gespeichert wird wie gewohnt.
- Nachtrag (1.78.0, Wunsch des Nutzers): **jedes PDF** lässt sich in ONLYOFFICE ausfüllen, markieren und kommentieren,
  auch fremde Formulare ohne Vorlage. Liegt es nur in paperless (Posteingang, Mail-Abruf), holt der Editor die aktuelle
  Fassung als Datei des Dokuments; das Archiv legt das Dokument des Büros bei Bedarf an. Gespeichert wird als neue
  Fassung in paperless (Hook Document/PaperlessFassung), das Original bleibt als erste Fassung. Folge: ONLYOFFICE
  schreibt das PDF neu, eine digitale Signatur gilt nur für die erste Fassung. Verworfen: pdf.js im Browser (mehrere MB,
  weniger Werkzeuge, eigener Speicherweg).

## Folgen

- Neue Abhängigkeit auf dem Server (qpdf), dokumentiert im README unter „Installieren“.
- Verworfen: eigener PDF-Parser in PHP (zu viele Sonderfälle), Füllen über den paperless-Container (Docker-Rechte des
  Webservers, abhängig vom Image), pdftk (nicht mehr gepflegt).
