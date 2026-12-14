#!/usr/bin/env bash
# Test für tools/sicherung.sh: Ziel muss eingehängt und außerhalb der eigenen Platte sein, im Ziel liegt nur
# Verschlüsseltes, ein Abbruch hinterlässt nichts, Prüfsummen erkennen Beschädigung, verschlüsselt ↔ entschlüsselt.
# Das Ziel ist ein Wegwerf-Plattenabbild unter /Volumes, der Schlüssel ein Wegwerfschlüssel. Die Sicherung liest die
# laufende Instanz nur (Dump, paperless- und Pocket-ID-Export).
# Aufruf: bash tests/sicherung-test.sh
# SPDX-License-Identifier: AGPL-3.0-or-later
set -uo pipefail

HIER="$(cd "$(dirname "$0")/.." && pwd)"
SKRIPT="$HIER/tools/sicherung.sh"
TMP="$(mktemp -d)"
FEHLER=0
VOL=""

aufraeumen() {
    [[ -n "$VOL" ]] && hdiutil detach -quiet -force "$VOL" 2>/dev/null
    rm -rf "$TMP"
}
trap aufraeumen EXIT

check() {   # check BESCHREIBUNG ERGEBNIS ERWARTET
    if [[ "$2" == "$3" ]]; then echo "  ok    $1"; else echo "  FEHLER $1: »$2« statt »$3«"; FEHLER=1; fi
}
# Sicherung mit Testschlüssel aufrufen; gibt Rückgabewert und Ausgabe in $RC/$OUT zurück
lauf() { OUT="$(env SICHERUNG_EMPFAENGER="$TMP/empfaenger.txt" SICHERUNG_STAND="$TMP/stand" "$@" 2>&1)"; RC=$?; }

age-keygen -o "$TMP/schluessel.txt" 2>/dev/null
age-keygen -y "$TMP/schluessel.txt" > "$TMP/empfaenger.txt"

echo "Ziel"
lauf env -u SICHERUNG_ZIEL bash "$SKRIPT"
check "ohne Ziel: Fehler" "$RC" 1
check "ohne Ziel: Meldung" "$(grep -c 'SICHERUNG_ZIEL' <<<"$OUT")" 1

lauf env SICHERUNG_ZIEL=/Volumes/Gibt-es-nicht-$$ bash "$SKRIPT"
check "nicht eingehängt: Fehler" "$RC" 1
check "nicht eingehängt: nichts angelegt" "$([[ -e /Volumes/Gibt-es-nicht-$$ ]] && echo da || echo fehlt)" fehlt

mkdir -p "$TMP/lokal"
lauf env SICHERUNG_ZIEL="$TMP/lokal" bash "$SKRIPT"
check "gleiche Platte: Fehler" "$RC" 1
check "gleiche Platte: Meldung" "$(grep -c 'derselben Platte' <<<"$OUT")" 1

# Wegwerf-Laufwerk
hdiutil create -quiet -size 1g -fs APFS -volname "SicherungTest$$" -type SPARSE "$TMP/ziel.sparseimage"
VOL="$(hdiutil attach -nobrowse "$TMP/ziel.sparseimage" 2>/dev/null | awk -F'\t' '/\/Volumes\//{print $NF}')"
check "Testlaufwerk eingehängt" "$([[ -d "$VOL" ]] && echo ja)" ja

lauf env SICHERUNG_ZIEL="$VOL" SICHERUNG_EMPFAENGER="$TMP/fehlt.txt" bash "$SKRIPT"
check "ohne Empfängerschlüssel: Fehler" "$RC" 1
check "ohne Empfängerschlüssel: nichts im Ziel" "$(ls "$VOL" | grep -c '^20')" 0

echo "Abbruch mittendrin (docker schlägt fehl)"
mkdir -p "$TMP/bin"; printf '#!/bin/sh\nexit 7\n' > "$TMP/bin/docker"; chmod +x "$TMP/bin/docker"
lauf env SICHERUNG_ZIEL="$VOL" PATH="$TMP/bin:$PATH" bash "$SKRIPT"
check "Abbruch: Fehler" "$RC" 1
check "Abbruch: kein Rest im Ziel" "$(ls -A "$VOL" | grep -cv '^\.')" 0
check "Abbruch: kein Stand vermerkt" "$([[ -f "$TMP/stand" ]] && echo da || echo fehlt)" fehlt

echo "Sicherung"
lauf env SICHERUNG_ZIEL="$VOL" bash "$SKRIPT"
check "Sicherung: Rückgabewert" "$RC" 0
ORDNER="$(tail -1 <<<"$OUT")"
check "letzte Zeile ist der Ordner" "$([[ -d "$ORDNER" && "$ORDNER" == "$VOL"/20* ]] && echo ja)" ja
check "Stand vermerkt" "$([[ -s "$TMP/stand" ]] && echo da)" da
for teil in espocrm.sql.gz espocrm-dateien.tar.gz paperless.zip pocket-id.zip dienste.env; do
    check "$teil verschlüsselt vorhanden" "$([[ -s "$ORDNER/$teil.age" ]] && echo ja)" ja
done
check "nur .age und Prüfsummen im Ordner" "$(ls "$ORDNER" | grep -cvE '\.age$|^pruefsummen\.sha256$')" 0
check "kein Klartext-Kopf (gzip/zip/SQL)" \
    "$(cat "$ORDNER"/*.age | head -c 200000 | LC_ALL=C grep -c -a -E 'CREATE TABLE|PK\x03\x04|PASSWORD=' || true)" 0

dek() { age -d -i "$TMP/schluessel.txt" "$ORDNER/$1.age"; }
check "Datenbank entschlüsselt lesbar" "$(dek espocrm.sql.gz | gunzip | grep -c -m1 'CREATE TABLE')" 1
check "Dateien entschlüsselt lesbar" "$(dek espocrm-dateien.tar.gz | tar -tzf - | grep -c '^data/config-internal.php$')" 1
dek paperless.zip > "$TMP/p.zip"
check "paperless-Export lesbar" "$(unzip -l "$TMP/p.zip" | grep -c ' manifest.json$')" 1
dek pocket-id.zip > "$TMP/pid.zip"
check "Pocket-ID-Export lesbar" "$(unzip -l "$TMP/pid.zip" | grep -c ' database.json$')" 1
check "dienste.env lesbar" "$(dek dienste.env | grep -c '^PAPERLESS_SECRET_KEY=')" 1
rm -f "$TMP/p.zip" "$TMP/pid.zip"
check "kein Exportrest im paperless-Container" \
    "$(docker compose -f "$HIER/tools/dienste/compose.yaml" --env-file "$HOME/Library/Application Support/Betreuung/dienste.env" \
        exec -T paperless sh -c 'ls -A /usr/src/paperless/export | wc -l' | tr -d ' ')" 0

echo "Prüfsummen"
lauf env SICHERUNG_ZIEL="$VOL" bash "$SKRIPT" --pruefen
check "unverändert: bestanden" "$RC" 0
printf 'x' >> "$ORDNER/paperless.zip.age"   # angehängtes Byte ändert die Prüfsumme sicher
lauf env SICHERUNG_ZIEL="$VOL" bash "$SKRIPT" --pruefen "$ORDNER"
check "beschädigt: erkannt" "$RC" 1

echo "Automatischer Lauf"
lauf env SICHERUNG_ZIEL=/Volumes/Gibt-es-nicht-$$ bash "$SKRIPT" --automatisch
check "kürzlich gesichert, Ziel fehlt: still übersprungen" "$RC" 0
touch -t 202001010000 "$TMP/stand"
lauf env SICHERUNG_ZIEL=/Volumes/Gibt-es-nicht-$$ SICHERUNG_MELDEN=aus bash "$SKRIPT" --automatisch
check "überfällig, Ziel fehlt: Fehler" "$RC" 1

echo
if [[ $FEHLER == 0 ]]; then echo "Alle Tests bestanden."; else echo "Tests mit Fehlern."; exit 1; fi
