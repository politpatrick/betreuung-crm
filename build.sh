#!/usr/bin/env bash
# Baut das installierbare Paket dist/betreuung-<version>.zip
# SPDX-License-Identifier: AGPL-3.0-or-later
set -euo pipefail
cd "$(dirname "$0")"
VERSION="$(grep -o '"version": *"[^"]*"' src/manifest.json | sed 's/.*"\([^"]*\)"$/\1/')"
# frühere Fassungen der Word-Vorlagen (für die Aktualisierung bei der Installation) aus der Git-Historie
python3 tools/vorlagen-pruefsummen.py
mkdir -p dist
OUT="$PWD/dist/betreuung-$VERSION.zip"
rm -f "$OUT"
(cd src && zip -qr -X "$OUT" manifest.json files scripts)
echo "$OUT"
