#!/usr/bin/env bash
# Eine Anmeldung für CRM und paperless mit Pocket ID einrichten (Plan 31, ADR 0020).
# Führt durch die Schritte, die nur ein Mensch kann (Passkey anlegen, Apps in Pocket ID eintragen), und trägt danach
# alles ein: paperless über die env-Datei der Dienste, EspoCRM über tools/anmeldung.php. Geheimnisse werden nicht
# angezeigt und landen nie im Repository.
#   bash tools/anmeldung-einrichten.sh            einrichten
#   bash tools/anmeldung-einrichten.sh --zurueck  EspoCRM und paperless wieder mit eigenem Passwort
# SPDX-License-Identifier: AGPL-3.0-or-later
set -euo pipefail

REPO="$(cd "$(dirname "$0")/.." && pwd)"
COMPOSE_FILE="$REPO/tools/dienste/compose.yaml"
ENV_FILE="$HOME/Library/Application Support/Betreuung/dienste.env"
ESPO_DIR="${ESPO_DIR:-$HOME/Sites/espocrm}"
ESPO_URL="${ESPO_URL:-http://localhost:8090}"
PAPERLESS_URL="${PAPERLESS_URL:-http://localhost:8000}"
POCKET_ID_URL="${POCKET_ID_URL:-http://localhost:1411}"

schritt() { printf '\n\033[1;34m==> Schritt %s\033[0m\n' "$*"; }
weiter()  { read -r -p "    Erledigt? Weiter mit Enter … " _; }
die()     { printf '\033[1;31mFehler: %s\033[0m\n' "$*" >&2; exit 1; }
dc()      { docker compose -f "$COMPOSE_FILE" --env-file "$ENV_FILE" "$@"; }
# Wert in der env-Datei setzen oder ersetzen (Datei bleibt nur für den Benutzer lesbar)
setze()   { python3 - "$ENV_FILE" "$1" "$2" <<'PY'
import sys
pfad, name, wert = sys.argv[1:]
zeilen = [z for z in open(pfad, encoding='utf-8').read().splitlines() if not z.startswith(name + '=')]
zeilen.append(f"{name}='{wert}'")
open(pfad, 'w', encoding='utf-8').write('\n'.join(zeilen) + '\n')
PY
}

[[ -s "$ENV_FILE" ]] || die "Keine Zugangsdaten unter $ENV_FILE – zuerst tools/install-dienste-macos.sh ausführen."

if [[ "${1:-}" == "--zurueck" ]]; then
  php "$REPO/tools/anmeldung.php" zurueck "$ESPO_DIR"
  setze PAPERLESS_APPS ""
  setze PAPERLESS_SOCIALACCOUNT_PROVIDERS "{}"
  dc up -d paperless
  echo "paperless: Anmeldung wieder nur mit eigenem Passwort. Pocket ID läuft weiter (stoppen: docker compose … stop pocket-id)."
  exit 0
fi

schritt "1/5: Pocket ID starten"
dc up -d --no-deps pocket-id
for _ in $(seq 1 60); do
  curl -s -m 3 -o /dev/null "$POCKET_ID_URL/.well-known/openid-configuration" && break
  sleep 2
done
curl -s -m 3 -o /dev/null "$POCKET_ID_URL/.well-known/openid-configuration" || die "Pocket ID antwortet nicht unter $POCKET_ID_URL."
echo "    Pocket ID läuft unter $POCKET_ID_URL."

BENUTZER="$(cd "$ESPO_DIR" && php -r 'require "bootstrap.php"; $a = new Espo\Core\Application(); $a->setupSystemUser();
  foreach ($a->getContainer()->getByClass(Espo\ORM\EntityManager::class)->getRDBRepository("User")
    ->where(["type" => ["admin", "regular"], "isActive" => true])->find() as $u) echo $u->get("userName"), " ";' 2>/dev/null || true)"

schritt "2/5: Dein Konto mit Passkey anlegen"
cat <<TEXT
    Öffne $POCKET_ID_URL im Browser (Safari oder Chrome) – es erscheint „Pocket ID einrichten“.
    - Benutzername: genau wie im CRM – dort gibt es: ${BENUTZER:-(nicht ermittelt)}
    - Vorname, Nachname, E-Mail ausfüllen, „Administratorkonto erstellen“.
    - Danach den Passkey mit Touch ID bestätigen (am besten im iCloud-Schlüsselbund). Ein Passwort gibt es nicht.
TEXT
weiter

schritt "3/5: Gruppe für Admins"
cat <<TEXT
    In Pocket ID: Verwaltung → Gruppen → „Gruppe hinzufügen“
    - Name: betreuung-admin (Pocket ID führt sie intern als betreuung_admin)
    - dich selbst als Mitglied hinzufügen; beide Apps auf diese Gruppe beschränken ist gut.
    Wer in dieser Gruppe ist, wird in paperless Superuser.
TEXT
weiter

schritt "4/5: App „Betreuung CRM“ in Pocket ID"
cat <<TEXT
    Verwaltung → OIDC-Clients → „Client hinzufügen“
    - Name: Betreuung CRM
    - Callback-URL: $ESPO_URL/oauth-callback.php
    - Logout-Callback-URL: $ESPO_URL
    - PKCE: an
    Speichern, dann Client-ID und Client-Secret hierher kopieren.
TEXT
read -r -p "    Client-ID: " ESPO_ID
read -r -s -p "    Client-Secret (wird nicht angezeigt): " ESPO_SECRET; echo
[[ -n "$ESPO_ID" && -n "$ESPO_SECRET" ]] || die "Client-ID und Secret werden gebraucht."

schritt "5/5: App „paperless“ in Pocket ID"
cat <<TEXT
    Noch einmal „Client hinzufügen“
    - Name: paperless
    - Callback-URL: $PAPERLESS_URL/accounts/oidc/pocketid/login/callback/
    - PKCE: an
    Speichern, dann Client-ID und Client-Secret hierher kopieren.
TEXT
read -r -p "    Client-ID: " PL_ID
read -r -s -p "    Client-Secret (wird nicht angezeigt): " PL_SECRET; echo
[[ -n "$PL_ID" && -n "$PL_SECRET" ]] || die "Client-ID und Secret werden gebraucht."

printf '\n\033[1;34m==> Trage ein\033[0m\n'
PROVIDERS="$(python3 -c 'import json, sys; print(json.dumps({"openid_connect": {"SCOPE": ["openid", "profile", "email", "groups"], "APPS": [{"provider_id": "pocketid", "name": "Pocket ID",
  "client_id": sys.argv[1], "secret": sys.argv[2], "settings": {"server_url": "http://pocket-id:1411", "oauth_pkce_enabled": True}}]}}))' "$PL_ID" "$PL_SECRET")"
setze PAPERLESS_APPS "allauth.socialaccount.providers.openid_connect"
setze PAPERLESS_SOCIALACCOUNT_PROVIDERS "$PROVIDERS"
dc up -d paperless
ESPO_OIDC_SECRET="$ESPO_SECRET" php "$REPO/tools/anmeldung.php" einschalten "$ESPO_ID" "$POCKET_ID_URL" "$ESPO_DIR"

cat <<TEXT

Fertig. So prüfst du es (am besten in einem privaten Fenster):
  1. $ESPO_URL öffnen → „Anmelden“ über Pocket ID → Touch ID.
  2. $PAPERLESS_URL öffnen → „Pocket ID“ → ohne zweite Anmeldung drin.
Notausgang: Admins können sich im CRM weiter mit Benutzername und Passwort anmelden.
Alles zurück: bash tools/anmeldung-einrichten.sh --zurueck
TEXT
