# 0021 Sicherung verschlüsselt mit age, Schlüssel getrennt, Wiederherstellung geprobt

**Status:** angenommen (Dezember 2026, Entscheidung des Nutzers)

## Kontext

`tools/sicherung.sh` legte Datenbank, Anhänge, paperless-Export, Pocket-ID-Export und `dienste.env` unverschlüsselt ab,
standardmäßig auf derselben Platte (`~/Betreuung-Sicherung`). Die Sicherung enthält Gesundheitsdaten und alle
Zugangsdaten der Dienste. Fehlte das externe Laufwerk, legte `mkdir -p` das Ziel unbemerkt auf der internen Platte an.
Die Prüfung spielte nur die Datenbank ein; eine vollständige Wiederherstellung war nie geprobt.

Geprüfte Werkzeuge: **age** (BSD-3, ein Programm, öffentliche Schlüssel), restic (Verschlüsselung und Deduplizierung,
aber das Passwort muss für die tägliche Sicherung auf dem Rechner liegen), APFS-verschlüsseltes Laufwerk (schützt nur
das Laufwerk, nicht ein NAS-Ziel, und ist an macOS gebunden).

## Entscheidung

- **age mit Schlüsselpaar.** Auf dem Rechner liegt nur der öffentliche Schlüssel
  (`sicherung-empfaenger.txt`); die automatische Sicherung kann verschlüsseln, aber nicht entschlüsseln. Der private
  Schlüssel entsteht mit `sicherung.sh --schluessel`, wird sofort mit Passphrase geschützt (als Text, ausdruckbar) und
  nie auf die eigene Platte oder das Sicherungslaufwerk geschrieben. Mehrere Empfänger (z. B. Vertretung) sind möglich.
- **Kein Klartext auf der Platte.** Jeder Teil geht per Pipe verschlüsselt ins Ziel; die Sicherung entsteht unter
  vorläufigem Namen und wird erst am Ende umbenannt; bei Abbruch werden Teilordner und paperless-Exportrest entfernt.
  Prüfsummen der verschlüsselten Dateien erlauben eine Prüfung ohne Schlüssel.
- **Ziel Pflicht und außerhalb des Rechners.** Kein Standardziel; nicht eingehängt oder dieselbe Platte (Vergleich
  der Einhängepunkte per `df -P`) ist ein Fehler. Unbeaufsichtigt (launchd) zusätzlich als Mitteilung; Protokoll unter
  `~/Library/Logs`. launchd startet auch beim Einhängen eines Laufwerks und holt eine überfällige Sicherung nach
  (MacBook ohne dauerhaft angeschlossenes Ziel).
- **Wiederherstellung wird geprobt**, nicht nur gezählt: `tools/wiederherstellung.sh --test` spielt eine Sicherung in
  eine leere, getrennte Testinstanz (eigener Ordner, eigene Datenbank, Compose-Projekt `betreuung-test`,
  `compose.test.yaml`) und prüft sie. Es schreibt immer nur eine Instanz: Die Testinstanz ruft keine Mails ab,
  paperless-Workflows sind aus, alle Adressen zeigen auf die Testdienste. Die laufende Instanz wird nur gelesen.
- Der Kern (age, Pipes, `df -P`) läuft auch unter Linux; nur Zeitplan und Mitteilung sind macOS-spezifisch.

## Folgen

- Ohne privaten Schlüssel und Passphrase sind alle Sicherungen wertlos – die Aufbewahrung steht in der README.
- Der Probelauf braucht den Schlüssel und läuft deshalb nicht automatisch; `--pruefen` (Prüfsummen) schon.
- **paperless exportiert keine API-Tokens.** Nach einer Wiederherstellung muss das Token, mit dem das CRM paperless
  anspricht, neu hinterlegt werden (Probelauf: aus der gesicherten Integration; README: neues Token). Gefunden im
  ersten Probelauf am 14.12.2026.
- Die EspoCRM-Testinstanz läuft mit dem PHP-eigenen Server und einem Router (`espocrm-test-router.php`), ohne nginx
  anzufassen. Läuft EspoCRM später im Container, entfallen Router und Programmkopie; das Format der Sicherung bleibt.
- Alte unverschlüsselte Sicherungen meldet das Skript als Hinweis; löschen muss sie der Nutzer.
