#!/usr/bin/env bash
# Baut die Mac-App ohne Xcode (Command Line Tools genügen): SwiftPM übersetzt, das Skript legt das App-Paket an und
# signiert es ad hoc (nur für diesen Mac; Weitergabe braucht eine Developer-ID, ADR 0022).
# Aufruf: bash app-swiftui/bauen.sh   → app-swiftui/build/Betreuung.app (öffnen mit: open app-swiftui/build/Betreuung.app)
# SPDX-License-Identifier: AGPL-3.0-or-later
set -euo pipefail

HIER="$(cd "$(dirname "$0")" && pwd)"
APP="$HIER/build/Betreuung.app"

swift build -c release --package-path "$HIER"
rm -rf "$APP"
mkdir -p "$APP/Contents/MacOS" "$APP/Contents/Resources"
cp "$(swift build -c release --package-path "$HIER" --show-bin-path)/Betreuung" "$APP/Contents/MacOS/"
cp "$HIER/Resources/Info.plist" "$APP/Contents/"
codesign --force --sign - "$APP"
echo "$APP"
