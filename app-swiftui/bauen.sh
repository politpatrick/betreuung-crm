#!/usr/bin/env bash
# Baut die Mac-App ohne Xcode (Command Line Tools genügen): SwiftPM übersetzt, das Skript legt das App-Paket an und
# signiert es ad hoc (nur für diesen Mac; Weitergabe braucht eine Developer-ID, ADR 0022).
# Aufruf: bash app-swiftui/bauen.sh   → app-swiftui/build/Betreuung.app und /Programme/Betreuung.app (öffnen: open -a Betreuung)
# SPDX-License-Identifier: AGPL-3.0-or-later
set -euo pipefail

HIER="$(cd "$(dirname "$0")" && pwd)"
APP="$HIER/build/Betreuung.app"

swift build -c release --package-path "$HIER"
rm -rf "$APP"
mkdir -p "$APP/Contents/MacOS" "$APP/Contents/Resources"
cp "$(swift build -c release --package-path "$HIER" --show-bin-path)/Betreuung" "$APP/Contents/MacOS/"
cp "$HIER/Resources/Info.plist" "$APP/Contents/"
# App-Icon aus dem Symbol des CRM (Resources/AppIcon.svg), ohne Xcode
ICONSET="$(mktemp -d)/AppIcon.iconset"
swift "$HIER/icon-erzeugen.swift" "$HIER/Resources/AppIcon.svg" "$ICONSET"
iconutil -c icns "$ICONSET" -o "$APP/Contents/Resources/AppIcon.icns"
rm -rf "$(dirname "$ICONSET")"
codesign --force --sign - "$APP"

# Zusätzlich nach /Programme, damit Launchpad und Spotlight die App finden (Wunsch des Nutzers, 17.12.2026). Läuft
# die App gerade, bleibt sie offen: die neue Fassung gilt nach dem nächsten Start.
if [ -w /Applications ]; then
  rm -rf /Applications/Betreuung.app
  ditto "$APP" /Applications/Betreuung.app
  echo "/Applications/Betreuung.app"
else
  echo "$APP (nach /Programme nicht kopiert: keine Schreibrechte)"
fi
