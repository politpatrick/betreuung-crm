# 0025 Einzelplatz und Büro: eine Installation in Docker, Mac und Windows

**Status:** zurückgestellt bis zur Veröffentlichung (Entscheidung des Nutzers, 18.12.2026) – Entwurf; ersetzt nach
Annahme ADR 0006. Bis dahin wird inhaltlich weitergebaut, die heutige Einrichtung (ADR 0006) bleibt.

## Kontext

Der Nutzer will das Büro nicht online hosten. Es soll entweder **lokal auf einem PC** laufen (Einzelplatz) oder für
ein **Büro mit mehreren Arbeitsplätzen**; Fernzugriff kann später dazukommen (Entwicklungsplan Punkt 39, zurückgestellt).
Vorgaben: **macOS und Windows**, **kein NAS** vorhanden, Zertifikate aus einer **eigenen Zertifizierungsstelle**.

Heute läuft EspoCRM nativ über Homebrew (nur macOS), paperless, ONLYOFFICE, Pocket ID und der Zugang (Caddy) in Docker
(ADR 0006). Eingerichtet wird über macOS-Skripte (`install-espocrm-macos.sh`, `install-dienste-macos.sh`), gesichert
über `sicherung.sh` (bash).

Die naheliegende Lösung „Programm auf jedem PC, Daten auf einem Netzlaufwerk“ scheidet aus: Das Büro hängt an drei
Datenbanken (MariaDB, PostgreSQL, Redis) und am Suchindex von paperless. Deren Dateien dürfen nicht auf einer
Netzwerkfreigabe liegen – Dateisperren über SMB sind unzuverlässig, gleichzeitiger Zugriff oder ein kurzer
Netzaussetzer beschädigt sie unbemerkt.

## Entscheidung (Vorschlag)

1. **Ein Rechner betreibt das Büro, alle anderen nutzen es.** Einzelplatz: der eigene Mac oder PC. Büro: einer der
   Rechner im Büro (dauerhaft eingeschaltet, Ruhezustand aus) oder später ein eigener kleiner Rechner. Die anderen
   Arbeitsplätze greifen mit dem Browser (Windows: Edge/Chrome, Passkey über Windows Hello) oder der Mac-App zu.
2. **Alles in Docker, auch EspoCRM.** Eine Compose-Datei für alle Dienste: EspoCRM (eigenes Abbild auf Basis des
   offiziellen `espocrm/espocrm`, dazu `qpdf` und die Erweiterung), EspoCRM-Daemon für Hintergrundaufgaben und Cron,
   MariaDB, paperless mit PostgreSQL und Redis, ONLYOFFICE, Pocket ID, Caddy als einziger Eingang. Damit läuft
   dasselbe Paket auf macOS (Colima oder Docker Desktop) und Windows (Docker Desktop mit WSL 2; für kleine Unternehmen
   ohne Gebühr – vor Auslieferung an Dritte die Bedingungen prüfen). Daten liegen in Docker-Volumes, nicht in
   Windows-Ordnern (Geschwindigkeit, Dateirechte).
3. **Zwei Betriebsarten, ein Einrichtungsschritt:**
   - **Einzelplatz:** nur `localhost`, kein Zertifikat nötig (Passkeys funktionieren dort heute schon).
   - **Büro:** fester Name im Büronetz (z. B. `buero.local` oder ein Eintrag im Router), HTTPS aus der **eigenen
     Zertifizierungsstelle** (Caddy `tls internal`). Deren Stammzertifikat wird einmal auf jedem Arbeitsplatz
     installiert (macOS: Schlüsselbund; Windows: Zertifikatspeicher „Vertrauenswürdige Stammzertifizierungsstellen“;
     iPhone: Profil). Pocket ID, CRM, paperless und ONLYOFFICE erhalten ihre Adressen aus diesem Namen.
   - Wechsel Einzelplatz → Büro: Name einstellen, Stammzertifikat verteilen, Passkeys einmal neu anlegen.
4. **Einrichtung je System dünn, Logik gemeinsam:** `installieren.sh` (macOS) und `installieren.ps1` (Windows) prüfen
   Docker, fragen Betriebsart, Name und Ablageordner ab, erzeugen Zugangsdaten in der Konfiguration des Rechners (nie
   im Repository) und starten die Dienste. Alles Weitere (Datenbank anlegen, Erweiterung installieren, Pocket ID,
   paperless-Gestaltung) erledigt ein Einrichtungscontainer – einmal geschrieben, auf beiden Systemen gleich.
5. **Sicherung im Container**, nicht mehr als bash-Skript: verschlüsselt (ADR 0021) in einen frei wählbaren Ordner,
   ohne NAS z. B. eine externe Festplatte oder eine Freigabe auf einem anderen Rechner. Wiederherstellung auf einen
   neuen Rechner ist der Weg für Hardwaretausch und für den Umzug Einzelplatz → Büro.
6. **Scanordner als Freigabe:** Der Eingangsordner von paperless liegt auf dem Büro-Rechner und wird im Büronetz
   freigegeben; Scanner und NAPS2 legen dort ab. Er enthält nur noch nicht eingelesene Dateien – die einzige
   Netzwerkfreigabe im System.
7. **Entwicklung bleibt nativ** (Homebrew, schnelle Tests mit `bootstrap.php`); ein Probelauf prüft jede Version
   zusätzlich im Docker-Paket.

## Folgen

- Ein Paket für beide Systeme und beide Betriebsarten; die Mac-App bleibt (Serveradresse wählbar), Windows nutzt den
  Browser.
- Mehr Arbeitsspeicher als bisher nötig: rund 8 GB frei für das Büro (ONLYOFFICE 2–4 GB, paperless 1–2 GB, EspoCRM
  mit MariaDB 1 GB); Empfehlung für den Büro-Rechner 16 GB.
- Eigene Felder (ADR 0023) liegen bei EspoCRM in `custom/` – sie gehören in ein eigenes Volume und in Sicherung und
  Umzug, sonst fehlen sie nach einer Wiederherstellung.
- Beim Umzug des heutigen Mac-Bestands: Sicherung aus der nativen Installation, Wiederherstellung ins Docker-Paket
  (Datenbank, Uploads, `custom/`, paperless-Export, Pocket ID); danach Passkeys neu, falls der Name wechselt.
- ADR 0006 wird ersetzt; `install-espocrm-macos.sh` und `install-dienste-macos.sh` bleiben nur für die Entwicklung.

## Offene Punkte vor dem Bau

- Namen im Büronetz: `.local` (mDNS) funktioniert auf macOS und Windows 10/11 ohne Router-Einstellung; ob Passkeys
  (WebAuthn) unter `.local` mit eigener Zertifizierungsstelle in Safari, Chrome und Edge zuverlässig gehen, prüft ein
  Probelauf zuerst. Ausweg: Name über den Router oder die hosts-Datei.
- Docker auf Windows: Docker Desktop oder eine freie Alternative (Podman Desktop, Rancher Desktop) – im Probelauf auf
  einem Windows-Rechner testen.
- Anzahl gleichzeitiger Nutzer (ONLYOFFICE Community: bis 20 gleichzeitig geöffnete Dokumente).

## Bauplan (wenn es so weit ist)

| Schritt | Inhalt | Prüfkriterium |
|---|---|---|
| 1 Probelauf | EspoCRM als Container (qpdf, Erweiterung) neben den Diensten; `.local` mit eigener Zertifizierungsstelle und Passkeys in Safari, Chrome, Edge | ganzer Ablauf im Container; Passkeys unter `.local` |
| 2 Ein Paket | eine Compose-Datei, Caddy als einziger Eingang, Docker-Volumes, `custom/` als eigenes Volume | Büro startet mit einem Befehl auf dem Mac |
| 3 Einrichtung | `installieren.sh` / `installieren.ps1` (Betriebsart, Name, Sicherungsordner), Einrichtung im Container | Neuinstallation auf leerem Rechner |
| 4 Sicherung und Umzug | Sicherung als Container, verschlüsselt in den gewählten Ordner; Wiederherstellung auf anderem Rechner | heutiger Mac-Bestand vollständig im neuen Paket |
| 5 Windows | Test auf Windows (Docker Desktop oder freie Alternative), README und ADR | Büro auf Windows, Arbeitsplatz im Browser |

Annahmen noch zu bestätigen: kleines Büro (1–5 gleichzeitig), heutiger Mac-Bestand zieht per Sicherung um.
