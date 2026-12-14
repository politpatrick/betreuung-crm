#!/usr/bin/env bash
# Verschlüsselte Sicherung von EspoCRM (Datenbank, Anhänge, eigene Anpassungen, Konfiguration), paperless-ngx
# (document_exporter: Dokumente, Archiv-PDFs, Tags, Korrespondenten, Einstellungen), Pocket ID (Konten, Passkeys, Apps)
# und den Geheimnissen der Dienste (dienste.env). ONLYOFFICE hält keine Daten. Jeder Teil geht per Pipe verschlüsselt
# (age, ADR 0021) ins Ziel – auf der Platte entsteht kein Klartext. Auf diesem Rechner liegt nur der öffentliche
# Schlüssel; entschlüsseln kann nur der private Schlüssel, der getrennt aufbewahrt wird (README „Sichern“).
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Aufruf (Ziel außerhalb dieses Rechners: externes Laufwerk oder NAS, eingehängt):
#   bash tools/sicherung.sh --schluessel /Volumes/STICK/betreuung-sicherung.age
#                                              # einmalig: Schlüsselpaar erzeugen; privater Schlüssel mit Passphrase
#                                              # auf den Stick, öffentlicher nach $SICHERUNG_EMPFAENGER
#   SICHERUNG_ZIEL=/Volumes/Sicherung bash tools/sicherung.sh
#                                              # jetzt sichern; letzte Ausgabezeile = Ordner der Sicherung
#   bash tools/sicherung.sh --pruefen [ORDNER] # Prüfsummen der neuesten (oder angegebenen) Sicherung, ohne Schlüssel;
#                                              # Probelauf mit Schlüssel: tools/wiederherstellung.sh --test
#   bash tools/sicherung.sh --automatisch      # wie oben, aber nur wenn die letzte Sicherung älter als 20 h ist
#   SICHERUNG_ZIEL=… bash tools/sicherung.sh --einrichten
#                                              # täglich 12:30 und beim Einhängen eines Laufwerks (launchd, macOS)
#   bash tools/sicherung.sh --entfernen        # automatische Sicherung abschalten (vorhandene Sicherungen bleiben)
#
# Anpassbar: SICHERUNG_ZIEL (Pflicht), SICHERUNG_TAGE=30 (ältere Sicherungen im Ziel werden gelöscht),
# SICHERUNG_EMPFAENGER (öffentliche Schlüssel, ein age-Empfänger je Zeile), ESPO_DIR=~/Sites/espocrm,
# SICHERUNG_MELDEN=aus (keine Mitteilung bei Fehlern)
set -euo pipefail

HIER="$(cd "$(dirname "$0")" && pwd)"
COMPOSE_FILE="$HIER/dienste/compose.yaml"
KONFIG="$HOME/Library/Application Support/Betreuung"
ENV_FILE="$KONFIG/dienste.env"
ESPO="${ESPO_DIR:-$HOME/Sites/espocrm}"
ZIEL="${SICHERUNG_ZIEL:-}"
TAGE="${SICHERUNG_TAGE:-30}"
EMPFAENGER="${SICHERUNG_EMPFAENGER:-$KONFIG/sicherung-empfaenger.txt}"
STAND="${SICHERUNG_STAND:-$KONFIG/sicherung-stand}"   # Zeitpunkt der letzten gelungenen Sicherung (für --automatisch)
PROTOKOLL="$HOME/Library/Logs/Betreuung/sicherung.log"
PLIST="$HOME/Library/LaunchAgents/de.betreuung.sicherung.plist"
TEILE=(espocrm.sql.gz espocrm-dateien.tar.gz paperless.zip pocket-id.zip dienste.env)
EXPORT=/usr/src/paperless/export

if [[ -t 1 ]]; then log() { printf '\n\033[1;34m==> %s\033[0m\n' "$*"; }; else log() { printf '\n%s ==> %s\n' "$(date '+%F %T')" "$*"; }; fi
# Ohne Terminal (launchd) sieht niemand die Ausgabe: Fehler zusätzlich als Mitteilung
melden() {
    [[ -t 2 || "${SICHERUNG_MELDEN:-}" == aus ]] && return 0
    command -v osascript >/dev/null && osascript -e "display notification \"$1\" with title \"Betreuung: Sicherung fehlgeschlagen\"" 2>/dev/null || true
}
GEMELDET=""
die()  { printf '\033[1;31mFehler: %s\033[0m\n' "$*" >&2; GEMELDET=1; melden "$*"; exit 1; }
dc()   { docker compose -f "$COMPOSE_FILE" --env-file "$ENV_FILE" "$@"; }
pruefsumme() { if command -v sha256sum >/dev/null; then sha256sum "$@"; else shasum -a 256 "$@"; fi; }
einhaengepunkt() { df -P "$1" | awk 'NR == 2 { for (i = 6; i <= NF; i++) printf "%s%s", $i, (i < NF ? " " : "") }'; }
verschluesseln() { age -R "$EMPFAENGER" -o "$1"; }

ziel_pruefen() {
    [[ -n "$ZIEL" ]] || die "SICHERUNG_ZIEL ist nicht gesetzt – ein Ziel außerhalb dieses Rechners angeben (externes Laufwerk oder NAS)."
    [[ -d "$ZIEL" && -w "$ZIEL" ]] || die "Sicherungsziel $ZIEL ist nicht erreichbar – Laufwerk oder Netzlaufwerk eingehängt?"
    [[ "$(einhaengepunkt "$ZIEL")" != "$(einhaengepunkt "$HOME")" ]] \
        || die "Sicherungsziel $ZIEL liegt auf derselben Platte wie die Daten – das schützt nicht vor deren Ausfall oder Verlust."
}

# Zugangsdaten der EspoCRM-Datenbank als Optionsdatei (nicht in der Prozessliste sichtbar)
db_optionen() {
    php -r '$d = (include $argv[1])["database"];
        printf("[client]\nuser=\"%s\"\npassword=\"%s\"\nhost=\"%s\"\n%s", $d["user"], $d["password"], $d["host"] ?: "localhost",
            !empty($d["port"]) ? "port=" . $d["port"] . "\n" : "");' "$ESPO/data/config-internal.php"
}
db_name() { php -r 'echo (include $argv[1])["database"]["dbname"];' "$ESPO/data/config-internal.php"; }
# Der einzige Teil, der vom Betrieb von EspoCRM abhängt (heute nativ, ADR 0006)
db_dump() {
    mariadb-dump --defaults-extra-file="$OPT" --single-transaction --routines --triggers --default-character-set=utf8mb4 "$(db_name)"
}

export_leeren() { dc exec -T paperless sh -c "rm -rf $EXPORT/*" >/dev/null 2>&1 || true; }

# Bei jedem Ende ohne Erfolg: halbe Sicherung und Exportrest entfernen
TEIL="" OPT=""
abbruch() {
    local rc=$?
    trap - EXIT
    [[ -n "$OPT" ]] && rm -f "$OPT"
    if [[ $rc != 0 ]]; then
        [[ -n "$TEIL" ]] && rm -rf "$TEIL"
        export_leeren
        [[ -n "$GEMELDET" ]] || { printf '\033[1;31mFehler: Sicherung abgebrochen (siehe oben).\033[0m\n' >&2; melden "Sicherung abgebrochen"; }
        exit 1
    fi
}

sichern() {
    ziel_pruefen
    [[ -s "$EMPFAENGER" ]] || die "Kein öffentlicher Schlüssel in $EMPFAENGER – einmal: bash tools/sicherung.sh --schluessel /Volumes/STICK/betreuung-sicherung.age"
    [[ -f "$ESPO/data/config-internal.php" ]] || die "EspoCRM nicht gefunden unter $ESPO (ESPO_DIR setzen)."
    local name; name="$(date +%Y-%m-%d_%H%M)"
    local ordner="$ZIEL/$name"
    [[ ! -e "$ordner" ]] || die "$ordner gibt es schon – eine Minute warten."
    trap abbruch EXIT
    TEIL="$ZIEL/.$name.teil"
    mkdir -m 700 "$TEIL"
    OPT="$(mktemp)"; chmod 600 "$OPT"
    db_optionen > "$OPT"

    log "EspoCRM-Datenbank"
    db_dump | gzip | verschluesseln "$TEIL/espocrm.sql.gz.age"

    log "EspoCRM-Dateien (Anhänge, eigene Anpassungen, Konfiguration)"
    # data/ ohne Zwischenspeicher und Protokolle: Anhänge, Konfiguration, state.php, Zuordnung der Beispieldaten
    tar -czf - -C "$ESPO" --exclude data/cache --exclude data/tmp --exclude data/logs data custom client/custom \
        | verschluesseln "$TEIL/espocrm-dateien.tar.gz.age"

    log "paperless-ngx (document_exporter)"
    # Der Export entsteht im Export-Volume des Containers (Benutzer „paperless“) und wird von dort verschlüsselt gelesen
    export_leeren
    dc exec -T paperless document_exporter "$EXPORT" --zip --zip-name paperless --no-progress-bar
    dc exec -T paperless cat "$EXPORT/paperless.zip" | verschluesseln "$TEIL/paperless.zip.age"
    export_leeren

    # Pocket ID (ADR 0020): ohne Konten, Passkeys und Apps geht die Anmeldung nur noch über das Admin-Passwort
    log "Pocket ID (Export)"
    dc ps --status running --services | grep -qx pocket-id || die "Pocket ID läuft nicht – Dienste starten."
    dc exec -T pocket-id /app/pocket-id export --path - | verschluesseln "$TEIL/pocket-id.zip.age"

    # Geheimnisse der Dienste – nötig, um paperless und Pocket ID wiederherzustellen
    verschluesseln "$TEIL/dienste.env.age" < "$ENV_FILE"

    (cd "$TEIL" && pruefsumme *.age > pruefsummen.sha256)
    mv "$TEIL" "$ordner"; TEIL=""
    date '+%F %T' > "$STAND"

    log "Alte Sicherungen (älter als $TAGE Tage) entfernen"
    find "$ZIEL" -mindepth 1 -maxdepth 1 -type d -name '20??-??-??_????' -mtime +"$TAGE" -print -exec rm -rf {} +
    find "$ZIEL" -mindepth 1 -maxdepth 1 -type d -name '.20??-??-??_????.teil' -mtime +1 -exec rm -rf {} +
    local alt=0 d
    for d in "$HOME"/Betreuung-Sicherung/20??-??-??_???? "$ZIEL"/20??-??-??_????; do
        [[ -f "$d/espocrm.sql.gz" ]] && alt=$((alt + 1))
    done
    [[ $alt == 0 ]] || echo "Hinweis: $alt unverschlüsselte alte Sicherung(en) (~/Betreuung-Sicherung bzw. im Ziel) – nach bestandenem Probelauf löschen."

    du -sh "$ordner"
    echo "$ordner"
}

pruefen() {
    local ordner="${1:-}"
    if [[ -z "$ordner" ]]; then
        [[ -n "$ZIEL" && -d "$ZIEL" ]] || die "Sicherungsziel nicht erreichbar (SICHERUNG_ZIEL) – oder den Ordner angeben."
        ordner="$(ls -d "$ZIEL"/20??-??-??_???? 2>/dev/null | sort | tail -1)"
    fi
    [[ -n "$ordner" && -f "$ordner/pruefsummen.sha256" ]] || die "Keine verschlüsselte Sicherung gefunden (${ordner:-$ZIEL})."
    local t
    for t in "${TEILE[@]}"; do [[ -s "$ordner/$t.age" ]] || die "$ordner: $t.age fehlt."; done
    (cd "$ordner" && pruefsumme -c pruefsummen.sha256) || die "$ordner ist beschädigt (Prüfsumme weicht ab)."
    echo "Prüfsummen in Ordnung: $ordner"
    echo "Ob sie sich wiederherstellen lässt, zeigt erst der Probelauf: bash tools/wiederherstellung.sh --test $ordner --schluessel …"
}

schluessel() {
    local datei="${1:-}"
    [[ -n "$datei" ]] || die "Aufruf: bash tools/sicherung.sh --schluessel /Volumes/STICK/betreuung-sicherung.age"
    [[ ! -e "$datei" ]] || die "$datei gibt es schon – nicht überschreiben."
    local ordner; ordner="$(cd "$(dirname "$datei")" 2>/dev/null && pwd)" || die "Ordner für $datei fehlt (Stick eingesteckt?)."
    [[ "$(einhaengepunkt "$ordner")" != "$(einhaengepunkt "$HOME")" ]] \
        || die "Den privaten Schlüssel nicht auf diesem Rechner ablegen – auf einen Stick schreiben (siehe README)."
    if [[ -n "$ZIEL" && -d "$ZIEL" && "$(einhaengepunkt "$ordner")" == "$(einhaengepunkt "$ZIEL")" ]]; then
        die "Den privaten Schlüssel nicht auf das Laufwerk der Sicherungen legen."
    fi
    command -v age-keygen >/dev/null || die "age fehlt: brew install age"
    mkdir -p "$(dirname "$EMPFAENGER")"
    local id; id="$(age-keygen 2>/dev/null)"
    echo "Passphrase für den privaten Schlüssel wählen (gut merken oder im Passwortmanager ablegen):"
    printf '%s\n' "$id" | age -p -a -o "$datei"   # als Text (-a), damit er sich auch ausdrucken lässt
    printf '%s\n' "$id" | age-keygen -y >> "$EMPFAENGER"
    id=""
    echo "Privater Schlüssel (mit Passphrase): $datei"
    echo "Öffentlicher Schlüssel eingetragen: $EMPFAENGER"
}

einrichten() {
    [[ -n "$ZIEL" ]] || die "SICHERUNG_ZIEL angeben, z. B. SICHERUNG_ZIEL=/Volumes/Sicherung bash tools/sicherung.sh --einrichten"
    [[ -s "$EMPFAENGER" ]] || die "Erst den Schlüssel erzeugen: bash tools/sicherung.sh --schluessel /Volumes/STICK/betreuung-sicherung.age"
    mkdir -p "$(dirname "$PLIST")" "$(dirname "$PROTOKOLL")"
    cat > "$PLIST" <<EOF
<?xml version="1.0" encoding="UTF-8"?>
<!DOCTYPE plist PUBLIC "-//Apple//DTD PLIST 1.0//EN" "http://www.apple.com/DTDs/PropertyList-1.0.dtd">
<plist version="1.0"><dict>
  <key>Label</key><string>de.betreuung.sicherung</string>
  <key>ProgramArguments</key><array><string>/bin/bash</string><string>$HIER/sicherung.sh</string><string>--automatisch</string></array>
  <key>EnvironmentVariables</key><dict>
    <key>PATH</key><string>/opt/homebrew/bin:/usr/local/bin:/usr/bin:/bin</string>
    <key>SICHERUNG_ZIEL</key><string>$ZIEL</string>
    <key>SICHERUNG_TAGE</key><string>$TAGE</string>
    <key>ESPO_DIR</key><string>$ESPO</string>
  </dict>
  <key>StartCalendarInterval</key><dict><key>Hour</key><integer>12</integer><key>Minute</key><integer>30</integer></dict>
  <key>StartOnMount</key><true/>
  <key>StandardOutPath</key><string>$PROTOKOLL</string>
  <key>StandardErrorPath</key><string>$PROTOKOLL</string>
</dict></plist>
EOF
    launchctl bootout "gui/$(id -u)/de.betreuung.sicherung" 2>/dev/null || true
    launchctl bootstrap "gui/$(id -u)" "$PLIST"
    echo "Täglich um 12:30 und beim Einhängen eines Laufwerks (wenn die letzte Sicherung älter als 20 h ist) nach $ZIEL."
    echo "Protokoll: $PROTOKOLL – Fehler erscheinen zusätzlich als Mitteilung."
}

case "${1:-}" in
    --pruefen)     pruefen "${2:-}" ;;
    --schluessel)  schluessel "${2:-}" ;;
    --automatisch) [[ -f "$STAND" && -n "$(find "$STAND" -mmin -1200)" ]] && exit 0; sichern ;;
    --einrichten)  einrichten ;;
    --entfernen)   launchctl bootout "gui/$(id -u)/de.betreuung.sicherung" 2>/dev/null || true; rm -f "$PLIST"
                   echo "Automatische Sicherung abgeschaltet. Vorhandene Sicherungen bleiben im Ziel." ;;
    "")            sichern ;;
    *)             sed -n '2,25p' "$0"; exit 1 ;;
esac
