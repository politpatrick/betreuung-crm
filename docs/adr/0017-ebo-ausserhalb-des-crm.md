# 0017 eBO bleibt außerhalb des CRM

**Status:** angenommen (Dezember 2026, Ergebnis der Prüfung 2c.15); gilt auch für Punkt 14 (elektronischer Rechtsverkehr)

## Kontext

Geprüft wurde, ob das CRM Schreiben an Gerichte über das **eBO** (besonderes elektronisches Bürger- und
Organisationenpostfach) senden und von dort empfangen kann, frei, also ohne kostenpflichtiges Fremdprodukt.

Rechtslage (Stand Dezember 2026):

- Das eBO ist ein sicherer Übermittlungsweg (§ 10 ERVV). Voraussetzungen sind das OSCI-Protokoll, eine festgestellte
  Identität des Inhabers (§ 11 ERVV: Online-Ausweis über die SAFE-Webanwendung der Justiz, Notar oder qualifiziertes
  Siegel), ein Eintrag im Verzeichnis SAFE und eine Anmeldung bei jedem Versand.
- **Pflicht zum Senden:** Eine allgemeine Pflicht für Berufsbetreuer:innen besteht nicht, denn § 14b FamFG nennt nur
  Anwält:innen, Notar:innen und Behörden. In NRW müssen Vergütungsanträge (Formular BS 53, BeVeFoVO) seit dem 1.7.2026
  elektronisch eingereicht werden; zugelassen sind eBO, beA und Mein Justizpostfach.
- **Pflicht zum Empfangen:** § 173 Abs. 2 Nr. 1 ZPO verlangt einen sicheren Übermittlungsweg von „in professioneller
  Eigenschaft beteiligten Personen“. Einzelne Gerichte zählen Berufsbetreuer:innen dazu (LG Augsburg vom 9.1.2025,
  053 T 4110/24 e; AG Dillingen vom 21.10.2024), der BGH hat das noch nicht entschieden.

Technik:

- Ein eBO-Programm muss als **Drittprodukt** für die EGVP-Infrastruktur registriert sein. Das verlangen die
  Anforderungen der BLK-AG IT-Standards (V1.8). Dazu gehören OSCI-Transport 1.2, Zertifikate, die Registrierung des
  Postfachs in SAFE, eine Prüfung vor jedem Versand und eine XJustiz-Nachricht `xjustiz_nachricht.xml` bei jeder
  Sendung.
- Die OSCI-Bibliothek (Java) ist frei verfügbar, unter der Bremer Lizenz bzw. im EU-OSS-Katalog. Ein Client, der darauf
  aufbaut, wäre aber trotzdem ein eigenes registrierungspflichtiges Produkt.
- Laut Justizportal sind zugelassene eBO-Programme derzeit nur kostenpflichtig erhältlich, etwa von Governikus (COM
  Vibilia, seit 8/2026 auch eine REST-Ausgabe für Fachverfahren), procilon oder FP. Die Nutzung des Postfachs selbst
  ist kostenlos.
- **Mein Justizpostfach** (MJP) ist kostenlos. Man meldet sich mit der BundID an, es ist nur für natürliche Personen
  gedacht und läuft nur im Browser, ohne Schnittstelle. Nachrichten werden dort nach einiger Zeit gelöscht.

## Entscheidung

- **Kein eBO-Client im CRM** und keine eigene OSCI-Anbindung. Ein registrierungspflichtiges Produkt zu entwickeln, zu
  zertifizieren und zu pflegen, stünde in keinem Verhältnis zum Nutzen. Außerdem gehört das Postfach der Person, die
  identifiziert wurde, nicht dem CRM.
- Versendet und empfangen wird mit einem zugelassenen eBO-Programm oder mit dem MJP. Das CRM liefert dafür die
  Dokumente: Briefe, Berichte und Formulare als PDF (ONLYOFFICE bzw. qpdf).
- Eine kostenpflichtige Anbindung, etwa über die Governikus REST-Ausgabe, nur auf ausdrücklichen Wunsch und mit einem
  eigenen ADR.

## Folgen

- Gesendete und empfangene Gerichtspost kommt wie andere Post in die Akte: Sie wird im Posteingang abgelegt
  (paperless), und daraus entstehen Aufgaben.
- Möglich, aber nicht gebaut: Viele eBO-Programme speichern Nachrichten als Dateien in einem Ordner. Diesen Ordner
  könnte man als Eingangsordner von paperless einrichten. Das Aktenzeichen aus `xjustiz_nachricht.xml` könnte dann die
  Person zuordnen. Das lohnt sich erst, wenn der Nutzer ein eBO-Programm einsetzt und dessen Ablage bekannt ist.
- Neu prüfen, wenn die Justiz einen kostenlosen eBO-Client oder eine MJP-Schnittstelle anbietet oder der BGH die
  Empfangspflicht entscheidet.

Quellen: §§ 10, 11 ERVV; § 14b FamFG; § 173 ZPO; justiz.de (ERV für Bürger:innen); egvp.justiz.de, „Teilnahme von
Drittanwendungen“ V1.8 vom 20.04.2022; Justiz NRW, Mitteilung vom 16.12.2025.
