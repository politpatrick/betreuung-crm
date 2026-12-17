#!/usr/bin/env bash
# paperless an die Gestaltung des CRM angleichen (Designvorgabe des Nutzers, 12/2026) – nur über die offiziellen
# Einstellungen, damit Updates nichts brechen: Titel „Betreuung · Dokumente“, Logo (das Symbol des CRM) und Akzentfarbe
# #1d1d1f für alle Konten; hell/dunkel folgt weiter der Systemeinstellung. Wiederholbar; ändert sonst nichts.
# Dunkelgrau statt Blau (Apple-Review 15.12.2026): mit eigener Farbe setzt paperless die Schrift der Kopfzeile grau
# (#abb2bf) – auf #0071e3 nur 2,2:1, auf #1d1d1f 7,9:1; die Leiste ist dann einfarbig wie in macOS.
#   bash tools/paperless-gestaltung.sh [Containername]
# SPDX-License-Identifier: AGPL-3.0-or-later
set -euo pipefail

REPO="$(cd "$(dirname "$0")/.." && pwd)"
C="${1:-betreuung-paperless-1}"
LOGO="$REPO/src/files/client/custom/modules/betreuung/img/favicon.svg"

docker cp "$LOGO" "$C:/tmp/betreuung-logo.svg" >/dev/null
docker exec "$C" python3 /usr/src/paperless/src/manage.py shell -c '
from django.contrib.auth.models import User
from django.core.files import File
from documents.models import UiSettings
from paperless.models import ApplicationConfiguration

FARBE = "#1d1d1f"

c = ApplicationConfiguration.objects.first() or ApplicationConfiguration.objects.create()
c.app_title = "Betreuung · Dokumente"
with open("/tmp/betreuung-logo.svg", "rb") as f:
    if c.app_logo:
        c.app_logo.delete(save=False)
    c.app_logo.save("betreuung.svg", File(f), save=False)
c.save()

for u in User.objects.exclude(username="AnonymousUser"):
    s, _ = UiSettings.objects.get_or_create(user=u, defaults={"settings": {}})
    werte = s.settings or {}
    werte.setdefault("theme", {})["color"] = FARBE
    s.settings = werte
    s.save()
    print("Akzentfarbe gesetzt:", u.username)
print("Titel und Logo gesetzt")
' 2>&1 | grep -v "objects imported"
docker exec "$C" rm -f /tmp/betreuung-logo.svg
