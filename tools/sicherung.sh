#!/usr/bin/env bash
# Sicherung von EspoCRM (Datenbank, Anhänge, eigene Anpassungen, Konfiguration) und paperless-ngx (document_exporter:
# Dokumente, Archiv-PDFs, Tags, Korrespondenten, Einstellungen) und Pocket ID (Konten, Passkeys, Apps). ONLYOFFICE hält
# keine Daten – Fassungen liegen in EspoCRM bzw. paperless.
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Aufruf:
#   bash tools/sicherung.sh                    # jetzt sichern nach $SICHERUNG_ZIEL (Standard ~/Betreuung-Sicherung)
#   bash tools/sicherung.sh --pruefen [ORDNER] # Sicherung prüfen (Standard: die neueste): Datenbank in eine
#                                              # Prüf-Datenbank einspielen und zählen, paperless- und Pocket-ID-Export zählen
#   bash tools/sicherung.sh --einrichten       # täglich um 12:30 per launchd (nachgeholt, wenn der Mac schlief)
#   bash tools/sicherung.sh --entfernen        # tägliche Sicherung abschalten (vorhandene Sicherungen bleiben)
#
# Anpassbar: SICHERUNG_ZIEL (am besten ein externes Laufwerk oder NAS – eine Sicherung auf derselben Platte schützt
# nicht vor deren Ausfall), SICHERUNG_TAGE=30 (ältere Sicherungen werden gelöscht), ESPO_DIR=~/Sites/espocrm
set -euo pipefail

HIER="$(cd "$(dirname "$0")" && pwd)"
COMPOSE_FILE="$HIER/dienste/compose.yaml"
ENV_FILE="$HOME/Library/Application Support/Betreuung/dienste.env"
ESPO="${ESPO_DIR:-$HOME/Sites/espocrm}"
ZIEL="${SICHERUNG_ZIEL:-$HOME/Betreuung-Sicherung}"
TAGE="${SICHERUNG_TAGE:-30}"
PLIST="$HOME/Library/LaunchAgents/de.betreuung.sicherung.plist"
PRUEF_DB="espocrm_sicherung_pruefung"
ADMIN="${SICHERUNG_DB_ADMIN:-mariadb}"   # Konto, das eine Prüf-Datenbank anlegen darf (Homebrew: eigener Mac-Benutzer)

if [[ -t 1 ]]; then log() { printf '\n\033[1;34m==> %s\033[0m\n' "$*"; }; else log() { printf '\n%s ==> %s\n' "$(date '+%F %T')" "$*"; }; fi
die()  { printf '\033[1;31mFehler: %s\033[0m\n' "$*" >&2; exit 1; }
dc()   { docker compose -f "$COMPOSE_FILE" --env-file "$ENV_FILE" "$@"; }

# Zugangsdaten der EspoCRM-Datenbank als Optionsdatei (nicht in der Prozessliste sichtbar)
db_optionen() {
    php -r '$d = (include $argv[1])["database"];
        printf("[client]\nuser=\"%s\"\npassword=\"%s\"\nhost=\"%s\"\n%s", $d["user"], $d["password"], $d["host"] ?: "localhost",
            !empty($d["port"]) ? "port=" . $d["port"] . "\n" : "");' "$ESPO/data/config-internal.php"
}
db_name() { php -r 'echo (include $argv[1])["database"]["dbname"];' "$ESPO/data/config-internal.php"; }

sichern() {
    [[ -f "$ESPO/data/config-internal.php" ]] || die "EspoCRM nicht gefunden unter $ESPO (ESPO_DIR setzen)."
    local ordner="$ZIEL/$(date +%Y-%m-%d_%H%M)" opt
    mkdir -p "$ordner"; chmod 700 "$ZIEL" "$ordner"
    opt="$(mktemp)"; chmod 600 "$opt"; trap 'rm -f "$opt"' RETURN
    db_optionen > "$opt"

    log "EspoCRM-Datenbank"
    mariadb-dump --defaults-extra-file="$opt" --single-transaction --routines --triggers --default-character-set=utf8mb4 \
        "$(db_name)" | gzip > "$ordner/espocrm.sql.gz"

    log "EspoCRM-Dateien (Anhänge, eigene Anpassungen, Konfiguration)"
    tar -czf "$ordner/espocrm-dateien.tar.gz" -C "$ESPO" data/upload custom client/custom data/config.php data/config-internal.php

    log "paperless-ngx (document_exporter)"
    # Exportordner des Images (gehört dem Benutzer „paperless“, unter dem der Exporter läuft)
    dc exec -T paperless sh -c 'rm -rf /usr/src/paperless/export/*'
    dc exec -T paperless document_exporter /usr/src/paperless/export --zip --zip-name paperless --no-progress-bar
    dc cp paperless:/usr/src/paperless/export/paperless.zip "$ordner/paperless.zip"
    dc exec -T paperless sh -c 'rm -rf /usr/src/paperless/export/*'

    # Pocket ID (ADR 0020): Konten, Passkeys, Apps – ohne sie geht die Anmeldung nur noch über das Admin-Passwort.
    # Der Export läuft im laufenden Dienst; entschlüsseln lässt er sich nur mit POCKET_ID_ENCRYPTION_KEY aus dienste.env.
    if dc ps --status running --services 2>/dev/null | grep -qx pocket-id; then
        log "Pocket ID (Export)"
        dc exec -T pocket-id /app/pocket-id export --path - > "$ordner/pocket-id.zip"
    fi

    # Geheimnisse der Dienste (JWT, paperless-Zugang) – nötig, um die Dienste wiederherzustellen
    [[ -f "$ENV_FILE" ]] && cp "$ENV_FILE" "$ordner/dienste.env"
    chmod -R go-rwx "$ordner"

    log "Alte Sicherungen (älter als $TAGE Tage) entfernen"
    find "$ZIEL" -mindepth 1 -maxdepth 1 -type d -name '20??-??-??_????' -mtime +"$TAGE" -print -exec rm -rf {} +

    du -sh "$ordner"
    echo "Sicherung fertig: $ordner"
}

pruefen() {
    local ordner="${1:-$(ls -d "$ZIEL"/20??-??-??_???? 2>/dev/null | sort | tail -1)}" opt
    [[ -n "$ordner" && -f "$ordner/espocrm.sql.gz" ]] || die "Keine Sicherung gefunden (${ordner:-$ZIEL})."
    opt="$(mktemp)"; chmod 600 "$opt"; trap 'rm -f "$opt"' RETURN
    db_optionen > "$opt"
    log "Prüfe $ordner"

    # Datenbank in eine eigene Prüf-Datenbank einspielen und mit der laufenden vergleichen
    $ADMIN -e "DROP DATABASE IF EXISTS \`$PRUEF_DB\`; CREATE DATABASE \`$PRUEF_DB\`;" \
        || die "Prüf-Datenbank lässt sich nicht anlegen (SICHERUNG_DB_ADMIN, z. B. \"mariadb -u root -p\")."
    gunzip -c "$ordner/espocrm.sql.gz" | $ADMIN "$PRUEF_DB"
    local fehler=0 t a b
    for t in betreuter account contact \`case\` task document attachment betreuung_abrechnung; do
        a=$($ADMIN -N -e "SELECT COUNT(*) FROM $t WHERE deleted = 0" "$PRUEF_DB")
        b=$(mariadb --defaults-extra-file="$opt" -N -e "SELECT COUNT(*) FROM $t WHERE deleted = 0" "$(db_name)")
        printf '  %-22s Sicherung %5s   laufend %5s\n' "$t" "$a" "$b"
    done
    # Anhänge: jede Datei, auf die die gesicherte Datenbank verweist, muss im Archiv liegen
    # (Kopien verweisen über source_id auf die Datei des Originals)
    local fehlend
    fehlend=$(comm -23 \
        <($ADMIN -N -e "SELECT DISTINCT COALESCE(source_id, id) FROM attachment
            WHERE deleted = 0 AND (storage IS NULL OR storage = 'EspoUploadDir')" "$PRUEF_DB" | sort) \
        <(tar -tzf "$ordner/espocrm-dateien.tar.gz" | sed -n 's#^data/upload/##p' | sort) | wc -l | tr -d ' ')
    printf '  %-22s %s\n' "Anhänge ohne Datei" "$fehlend"
    [[ "$fehlend" == 0 ]] || fehler=1
    $ADMIN -e "DROP DATABASE \`$PRUEF_DB\`;"

    # paperless: Dokumente im Export gegen die laufende Instanz (der Export enthält auch den Papierkorb; gezählt werden
    # die nicht gelöschten)
    local exp lauf
    exp=$(unzip -p "$ordner/paperless.zip" manifest.json | python3 -c 'import json,sys; print(sum(1 for o in json.load(sys.stdin) if o.get("model") == "documents.document" and not o["fields"].get("deleted_at")))')
    lauf=$(dc exec -T paperless python3 manage.py shell -c 'from documents.models import Document; print(Document.objects.count())' 2>/dev/null | tail -1)
    printf '  %-22s Sicherung %5s   laufend %5s\n' "paperless-Dokumente" "$exp" "$lauf"
    [[ "$exp" == "$lauf" ]] || fehler=1

    # Pocket ID: Konten und Apps im Export gegen die laufende Instanz (über deren eigenen Export, ohne Datenbankzugriff)
    if [[ -f "$ordner/pocket-id.zip" ]]; then
        local zaehle='import json,sys; t=json.load(sys.stdin)["tables"]; print(len(t.get("users",[])), len(t.get("clients",[])), len(t.get("webauthn_credentials",[])))'
        exp=$(unzip -p "$ordner/pocket-id.zip" database.json | python3 -c "$zaehle")
        lauf=$(dc exec -T pocket-id /app/pocket-id export --path - 2>/dev/null | python3 -c 'import sys,zipfile,io; sys.stdout.write(zipfile.ZipFile(io.BytesIO(sys.stdin.buffer.read())).read("database.json").decode())' | python3 -c "$zaehle")
        printf '  %-22s Sicherung %5s   laufend %5s   (Konten Apps Passkeys)\n' "Pocket ID" "$exp" "$lauf"
        [[ "$exp" == "$lauf" ]] || fehler=1
    fi

    [[ $fehler == 0 ]] && echo "Prüfung bestanden (Unterschiede bei EspoCRM-Zahlen = Änderungen seit der Sicherung)." \
        || die "Prüfung mit Abweichungen – siehe oben."
}

einrichten() {
    mkdir -p "$(dirname "$PLIST")" "$ZIEL"
    cat > "$PLIST" <<EOF
<?xml version="1.0" encoding="UTF-8"?>
<!DOCTYPE plist PUBLIC "-//Apple//DTD PLIST 1.0//EN" "http://www.apple.com/DTDs/PropertyList-1.0.dtd">
<plist version="1.0"><dict>
  <key>Label</key><string>de.betreuung.sicherung</string>
  <key>ProgramArguments</key><array><string>/bin/bash</string><string>$HIER/sicherung.sh</string></array>
  <key>EnvironmentVariables</key><dict>
    <key>PATH</key><string>/opt/homebrew/bin:/usr/local/bin:/usr/bin:/bin</string>
    <key>SICHERUNG_ZIEL</key><string>$ZIEL</string>
    <key>SICHERUNG_TAGE</key><string>$TAGE</string>
    <key>ESPO_DIR</key><string>$ESPO</string>
  </dict>
  <key>StartCalendarInterval</key><dict><key>Hour</key><integer>12</integer><key>Minute</key><integer>30</integer></dict>
  <key>StandardOutPath</key><string>$ZIEL/sicherung.log</string>
  <key>StandardErrorPath</key><string>$ZIEL/sicherung.log</string>
</dict></plist>
EOF
    launchctl bootout "gui/$(id -u)/de.betreuung.sicherung" 2>/dev/null || true
    launchctl bootstrap "gui/$(id -u)" "$PLIST"
    echo "Täglich um 12:30 nach $ZIEL (Protokoll: $ZIEL/sicherung.log)."
}

case "${1:-}" in
    --pruefen)    pruefen "${2:-}" ;;
    --einrichten) einrichten ;;
    --entfernen)  launchctl bootout "gui/$(id -u)/de.betreuung.sicherung" 2>/dev/null || true; rm -f "$PLIST"
                  echo "Tägliche Sicherung abgeschaltet. Vorhandene Sicherungen liegen weiter in $ZIEL." ;;
    "")           sichern ;;
    *)            sed -n '2,16p' "$0"; exit 1 ;;
esac
